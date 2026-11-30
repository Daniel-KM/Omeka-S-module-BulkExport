<?php declare(strict_types=1);

namespace BulkExport\Formatter;

use BulkExport\Exception\OutputException;
use BulkExport\Traits\ZipEntryNameTrait;
use Common\Stdlib\PsrMessage;
use Doctrine\DBAL\Connection;
use Laminas\Http\Response;
use Laminas\Http\Response\Stream;
use ZipArchive;

/**
 * Zip of the files of the media of the resources.
 */
class Zip extends AbstractFormatter
{
    use ZipEntryNameTrait;

    protected $label = 'zip';
    protected $extension = 'zip';
    protected $mediaType = 'application/zip';

    /**
     * Media types already compressed, so stored as is to save time.
     */
    const COMPRESSED_MEDIA_TYPES = [
        'application/epub+zip',
        'application/gzip',
        'application/pdf',
        'application/vnd.oasis.opendocument.',
        'application/vnd.openxmlformats-officedocument.',
        'application/x-7z-compressed',
        'application/x-bzip2',
        'application/x-rar-compressed',
        'application/x-xz',
        'application/zip',
        'audio/aac',
        'audio/flac',
        'audio/mp4',
        'audio/mpeg',
        'audio/ogg',
        'audio/webm',
        'image/avif',
        'image/gif',
        'image/heic',
        'image/jp2',
        'image/jpeg',
        'image/png',
        'image/webp',
        'video/',
    ];

    protected $defaultOptions = [
        // Original or a thumbnail type.
        'zip_files' => 'original',
        // Media types ("image/jpeg", "image/*") or extensions ("glb").
        'zip_media_types' => [],
        // Maximum number of files; no limit if empty.
        'zip_limit' => 0,
        // Maximum total size of files in MB; no limit if empty.
        'zip_max_size' => 0,
        'zip_files_naming' => 'item_folder',
    ];

    /**
     * @var string|null
     */
    protected $filepath;

    public function getContent()
    {
        $content = parent::getContent();
        if ($content !== null || $this->isOutput || !$this->filepath) {
            return $content;
        }
        $content = (string) file_get_contents($this->filepath);
        @unlink($this->filepath);
        $this->filepath = null;
        return $content;
    }

    /**
     * Stream the zip, that may be too big to be loaded in memory.
     */
    public function getResponse(): Response
    {
        if ($this->hasError || $this->process()->hasError) {
            throw new \Omeka\Mvc\Exception\RuntimeException((string) new PsrMessage(
                'Unable to format resources as {format}.', // @translate
                ['format' => $this->getLabel()]
            ));
        }

        $filepath = $this->isOutput ? $this->output : $this->filepath;
        $resourceType = $this->options['resource_type'] ?? 'resources';
        $id = $this->isSingle ? $this->resource->id() : null;
        $filename = $this->getFilename($resourceType, $this->getExtension(), $id);

        $response = new Stream();
        $response
            ->setStream(fopen($filepath, 'rb'))
            ->setStreamName($filepath);
        $response->setCleanup(!$this->isOutput);
        $response
            ->getHeaders()
            ->addHeaderLine('Content-Type: ' . $this->getMediaType())
            ->addHeaderLine('Content-Disposition: attachment; filename=' . $filename)
            ->addHeaderLine('Content-Length: ' . filesize($filepath))
            ->addHeaderLine('Cache-Control: max-age=0')
            ->addHeaderLine('Expires: 0')
            ->addHeaderLine('Pragma: public');
        return $response;
    }

    protected function reset(): self
    {
        $this->filepath = null;
        return parent::reset();
    }

    protected function process(): self
    {
        // The extension zip is not required to install the module.
        if (!class_exists('ZipArchive')) {
            $this->hasError = true;
            $this->logger->err(
                'The php extension "zip" is required to export the files.' // @translate
            );
            return $this;
        }

        $files = $this->listFiles();
        if (!$files) {
            throw new OutputException($this->translate(
                'No file to download.' // @translate
            ));
        }

        // The directory of exports is protected and sized for files, unlike
        // the system temp directory.
        $filepath = $this->isOutput ? $this->output : tempnam($this->basePath() . '/bulk_export', 'zip_');
        $zip = new ZipArchive();
        if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->hasError = true;
            $this->logger->err(
                'Unable to create the zip file {file}.', // @translate
                ['file' => $filepath]
            );
            return $this;
        }

        $basePath = $this->basePath();
        $naming = $this->options['zip_files_naming'];
        foreach ($files as $file) {
            $entryName = $this->zipEntryName($file, $naming);
            $zip->addFile($basePath . '/' . $file['file'], $entryName);
            if ($this->isCompressed($file['media_type'])) {
                $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
            }
        }
        $zip->close();

        if (!$this->isOutput) {
            $this->filepath = $filepath;
        }
        return $this;
    }

    /**
     * List the readable files of the allowed media of the resources.
     *
     * @return array[] Files with keys "file" (relative path), "item_id",
     *   "media_id" and "media_type".
     * @throws OutputException When there are more files or a bigger size than
     *   the limits.
     */
    protected function listFiles(): array
    {
        if (!$this->resourceIds) {
            return [];
        }

        $format = $this->options['zip_files'];
        $isOriginal = $format === 'original';

        // The resources may be items or media.
        $sql = <<<'SQL'
            SELECT `id`, `item_id`, `storage_id`, `extension`, `media_type`
            FROM `media`
            WHERE (`item_id` IN (:ids) OR `id` IN (:ids))
                AND `storage_id` IS NOT NULL
                AND `storage_id` != ''
                AND `__HAS__` = 1
            ORDER BY `item_id` ASC, `position` ASC, `id` ASC
            SQL;
        $rows = $this->services->get('Omeka\Connection')->executeQuery(
            strtr($sql, ['__HAS__' => $isOriginal ? 'has_original' : 'has_thumbnails']),
            ['ids' => $this->resourceIds],
            ['ids' => Connection::PARAM_INT_ARRAY]
        )->fetchAllAssociative();

        $patterns = $this->mediaTypePatterns();
        if ($patterns) {
            $rows = array_filter($rows, fn ($row) => $this->isMatchingType($row, $patterns));
        }
        if (!$rows) {
            return [];
        }

        // Check visibility via the api.
        $visibles = $this->api->search('media', ['id' => array_column($rows, 'id')], ['returnScalar' => 'id'])->getContent();
        $visibles = array_fill_keys(array_map('intval', $visibles), true);

        $plugins = $this->services->get('ControllerPluginManager');
        $isAllowedMediaContent = $plugins->has('isAllowedMediaContent')
            ? $plugins->get('isAllowedMediaContent')
            : null;

        $basePath = $this->basePath();
        $limit = (int) $this->options['zip_limit'];
        $maxSize = (int) $this->options['zip_max_size'];
        $totalSize = 0;

        $files = [];
        foreach ($rows as $row) {
            $mediaId = (int) $row['id'];
            if (!isset($visibles[$mediaId])) {
                continue;
            }
            // Module Access restricts the files of some visible media.
            if ($isAllowedMediaContent
                && !$isAllowedMediaContent($this->api->read('media', $mediaId)->getContent())
            ) {
                continue;
            }
            $file = $isOriginal
                ? 'original/' . $row['storage_id'] . (strlen((string) $row['extension']) ? '.' . $row['extension'] : '')
                : $format . '/' . $row['storage_id'] . '.jpg';
            $filepath = $basePath . '/' . $file;
            if (!is_readable($filepath)) {
                continue;
            }
            $files[] = [
                'file' => $file,
                'item_id' => (int) $row['item_id'],
                'media_id' => $mediaId,
                'media_type' => $isOriginal ? strtolower((string) $row['media_type']) : 'image/jpeg',
            ];
            if ($limit && count($files) > $limit) {
                throw new OutputException($this->translate(
                    'There are more than {limit} files to download. Refine the search to reduce the number of resources.', // @translate
                    ['limit' => $limit]
                ));
            }
            $totalSize += (int) filesize($filepath);
            if ($maxSize && $totalSize > $maxSize * 1048576) {
                throw new OutputException($this->translate(
                    'The files to download are bigger than {size} MB. Refine the search to reduce the number of resources.', // @translate
                    ['size' => $maxSize]
                ));
            }
        }

        return $files;
    }

    /**
     * Get the normalized list of media types and extensions, without dot.
     */
    protected function mediaTypePatterns(): array
    {
        $patterns = $this->options['zip_media_types'] ?: [];
        $patterns = array_map(fn ($v) => strtolower(ltrim(trim((string) $v), '.')), $patterns);
        return array_values(array_unique(array_filter($patterns, 'strlen')));
    }

    /**
     * Check a media against media types ("image/jpeg", "image/*") or extensions
     * ("glb").
     */
    protected function isMatchingType(array $row, array $patterns): bool
    {
        $mediaType = strtolower((string) $row['media_type']);
        $extension = strtolower((string) $row['extension']);
        foreach ($patterns as $pattern) {
            if (strpos($pattern, '/') === false) {
                if ($pattern === $extension) {
                    return true;
                }
            } elseif (substr($pattern, -2) === '/*') {
                if (strpos($mediaType, substr($pattern, 0, -1)) === 0) {
                    return true;
                }
            } elseif ($pattern === $mediaType) {
                return true;
            }
        }
        return false;
    }

    protected function isCompressed(string $mediaType): bool
    {
        foreach (self::COMPRESSED_MEDIA_TYPES as $compressedType) {
            if (strpos($mediaType, $compressedType) === 0) {
                return true;
            }
        }
        return false;
    }

    protected function basePath(): string
    {
        $config = $this->services->get('Config');
        return $config['file_store']['local']['base_path'] ?: (OMEKA_PATH . '/files');
    }

    protected function translate(string $message, array $context = []): string
    {
        return (new PsrMessage($message, $context))->setTranslator($this->translator)->__toString();
    }
}
