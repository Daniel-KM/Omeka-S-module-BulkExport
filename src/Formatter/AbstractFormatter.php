<?php declare(strict_types=1);

namespace BulkExport\Formatter;

use BulkExport\Traits\BatchProcessingTrait;
use Laminas\Http\PhpEnvironment\Response as HttpResponse;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Common\Stdlib\PsrMessage;

abstract class AbstractFormatter implements FormatterInterface
{
    use BatchProcessingTrait;

    // The list of managed resources should be managed by the FormatterManager.
    const RESOURCES = [
        'item' => 'items',
        'media' => 'media',
        'item-set' => 'item_sets',
        'digital-object' => 'digital_objects',
        'resource' => 'resources',
        'annotation' => 'annotations',
    ];

    /**
     * Limit for the loop to avoid heavy sql requests.
     *
     * @var int
     */
    const SQL_LIMIT = 100;

    /**
     * @var string
     */
    protected $label;

    /**
     * @var string
     */
    protected $extension;

    /**
     * @var string
     */
    protected $mediaType;

    /**
     * @var array
     */
    protected $defaultOptions = [];

    /**
     * @var \Omeka\Api\Manager
     */
    protected $api;

    /**
     * @var \Omeka\DataType\Manager
     */
    protected $dataTypeManager;

    /**
     * @var \Common\Stdlib\EasyMeta
     */
    protected $easyMeta;

    /**
     * @var \Laminas\Log\Logger
     */
    protected $logger;

    /**
     * @var \Laminas\ServiceManager\ServiceLocatorInterface
     */
    protected $services;

    /**
     * @var \Laminas\Mvc\I18n\Translator
     */
    protected $translator;

    /**
     * @var \Laminas\View\Renderer\PhpRenderer
     */
    protected $viewRenderer;

    /**
     * @var \Omeka\Api\Representation\AbstractResourceEntityRepresentation[]
     */
    protected $resources = [];

    /**
     * @var int[]
     */
    protected $resourceIds = [];

    /**
     * @var \Omeka\Api\Representation\AbstractResourceEntityRepresentation
     */
    protected $resource = null;

    /**
     * @var array
     */
    protected $query = [];

    /**
     * @var string|null
     */
    protected $output = null;

    /**
     * @var array
     */
    protected $options = [];

    /**
     * Note: The type "resources" can only be read by the api, not searched.
     *
     * @var string
     */
    protected $resourceType = null;

    /**
     * In formatter, it should be a single value, but for simplicity with
     * writer and traits, an array is available too. This is the json type.
     *
     * @var array
     */
    protected $resourceTypes;

    /**
     * @var bool
     */
    protected $isOutput = false;

    /**
     * @var bool
     */
    protected $isSingle = false;

    /**
     * @var bool
     */
    protected $isId = false;

    /**
     * @var bool
     */
    protected $isQuery = false;

    /**
     * @var bool
     */
    protected $hasError = false;

    /**
     * @var string|null
     */
    protected $content = null;

    /**
     * @var resource|null
     */
    protected $handle = null;

    public function __construct(ServiceLocatorInterface $services)
    {
        $this->services = $services;
        $this->api = $this->services->get('Omeka\ApiManager');
        $this->logger = $this->services->get('Omeka\Logger');
        $this->translator = $this->services->get('MvcTranslator');
        $this->easyMeta = $services->get('Common\EasyMeta');
        $this->viewRenderer = $services->get('ViewRenderer');
        $this->dataTypeManager = $services->get('Omeka\DataTypeManager');
    }

    /**
     * Get the service locator.
     *
     * This method provides compatibility with traits that use getServiceLocator().
     */
    public function getServiceLocator(): ServiceLocatorInterface
    {
        return $this->services;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getExtension(): string
    {
        return $this->extension;
    }

    public function getMediaType(): string
    {
        return $this->mediaType;
    }

    public function getContent()
    {
        if ($this->hasError) {
            return false;
        }
        $this->process();
        if ($this->isOutput) {
            return null;
        }
        return $this->content;
    }

    public function getResponse(): \Laminas\Http\Response
    {
        $content = $this->getContent();
        if ($content === false) {
            // Detailled results are logged.
            throw new \Omeka\Mvc\Exception\RuntimeException((string) new PsrMessage(
                'Unable to format resources as {format}.', // @translate
                ['format' => $this->getLabel()]
            ));
        }

        if ($content === null) {
            $content = $this->output ? (string) file_get_contents($this->output) : null;
        }

        $resourceType = $this->options['resource_type'] ?? 'resources';
        $id = $this->isSingle ? $this->resource->id() : null;
        $filename = $this->getFilename($resourceType, $this->getExtension(), $id);

        // TODO Use direct output if available (ods and php://output).

        $response = new HttpResponse();
        $response
            ->setContent($content);

        /** @var \Laminas\Http\Headers $headers */
        $headers = $response
            ->getHeaders()
            ->addHeaderLine('Content-Type: ' . $this->getMediaType())
            ->addHeaderLine('Content-Disposition: attachment; filename=' . $filename)
            // This is the strlen as bytes, not as character.
            ->addHeaderLine('Content-length: ' . strlen($content))
            // When forcing the download of a file over SSL, IE8 and lower
            // browsers fail if the Cache-Control and Pragma headers are not set.
            // @see http://support.microsoft.com/KB/323308
            ->addHeaderLine('Cache-Control: max-age=0')
            ->addHeaderLine('Expires: 0')
            ->addHeaderLine('Pragma: public');

        return $response;
    }

    public function format($resources, $output = null, array $options = []): self
    {
        $this->reset();

        $options += [
            'resource_type' => null,
            'metadata' => [],
            'metadata_size' => '',
            'metadata_exclude' => [],
            'metadata_exclude_size' => '',
            'limit' => 0,
            'site_slug' => '',
            'is_site_request' => false,
        ];
        $hasLimit = $options['limit'] > 0;

        if (!empty($options['resource_type']) && in_array($options['resource_type'], self::RESOURCES)) {
            $this->resourceType = $options['resource_type'];
        }
        // Only set resource_types from resource_type (singular) when
        // not already provided (e.g. from Job-based export options).
        if (empty($options['resource_types'])) {
            $options['resource_types'] = empty($this->resourceType)
                ? []
                : [$this->mapApiResourceToJsonResourceType($this->resourceType)];
        }

        // Some quick checks to prepare params in all cases.
        if (!empty($resources)) {
            $this->isId = is_numeric($resources);
            $isResource = is_object($resources)
                && $resources instanceof \Omeka\Api\Representation\AbstractResourceEntityRepresentation;
            // Some formats manage a single or a list of resources differently.
            $this->isSingle = $this->isId || $isResource;
            if ($this->isSingle) {
                if ($this->isId) {
                    // With single id, fetch resource early for easier process.
                    try {
                        $this->resource = $this->api->read($this->resourceType ?: 'resources', ['id' => $resources])->getContent();
                        $this->isId = false;
                    } catch (\Omeka\Api\Exception\NotFoundException $e) {
                        $this->hasError = true;
                    }
                } else {
                    $this->resource = $resources;
                }
                if (!$this->hasError) {
                    $this->resourceType = $this->resource->resourceName();
                    // Simplify for formats that manage single/list the same.
                    $this->resources = [$this->resource];
                    // Scope the used-properties lookup to this resource, else
                    // it scans the whole value table (CHAR_LENGTH, not
                    // indexable) on each export, e.g. when crawled.
                    $this->resourceIds = [$this->resource->id()];
                }
            } elseif (is_array($resources)) {
                $first = reset($resources);
                $isResource = is_object($first)
                    && $first instanceof \Omeka\Api\Representation\AbstractResourceEntityRepresentation;
                if ($isResource) {
                    $this->resources = $hasLimit ? array_slice($resources, 0, $options['limit']) : $resources;
                    // Scope to these resources (see single-resource case).
                    $this->resourceIds = array_values(array_unique(array_filter(array_map(
                        fn ($r) => (int) $r->id(),
                        $this->resources
                    ))));
                } else {
                    // This is a list of id if all keys are numeric.
                    $this->isId = count($resources) === count(array_filter($resources, 'is_numeric', ARRAY_FILTER_USE_KEY));
                    if ($this->isId) {
                        $this->resourceIds = array_values(array_unique(array_filter(array_map('intval', $resources))));
                        if ($hasLimit) {
                            $this->resourceIds = array_slice($this->resourceIds, 0, (int) $options['limit']);
                        }
                    } else {
                        $this->isQuery = true;
                        $this->query = $resources;
                        $this->hasError = empty($this->resourceType)
                            || ($this->resourceType === 'resources' && version_compare(\Omeka\Module::VERSION, '4.1', '<'));
                        if (!$this->hasError) {
                            // Most of the time, the query is processed by id
                            // for memory performance.
                            if ($hasLimit) {
                                $this->query['limit'] = (int) $options['limit'];
                            }
                            // Avoid an issue when the query contains a page
                            // without per_page and take main limit in account.
                            if (!empty($this->query['page'])) {
                                if (empty($this->query['per_page'])) {
                                    $this->query['per_page'] = (int) $this->services->get('Omeka\Settings')->get('pagination_per_page') ?: 25;
                                }
                                $this->query['offset'] = (int) ceil(($this->query['page'] - 1) * $this->query['per_page']);
                                $this->query['limit'] = $this->query['per_page'];
                                unset($this->query['page']);
                                unset($this->query['per_page']);
                            }
                            unset($this->query['page']);
                            unset($this->query['per_page']);
                            $this->resourceIds = $this->api->search($this->resourceType, $this->query, ['returnScalar' => 'id'])->getContent();
                            $this->isId = true;
                        }
                    }
                }
            } else {
                $this->hasError = true;
            }
        } elseif ($resources === false) {
            $this->hasError = true;
        }

        if (!$this->resourceType && !$this->hasError) {
            $this->resourceType = 'resources';
        }

        $this->output = $output;
        $this->isOutput = !empty($this->output);

        $this->options = $options + $this->defaultOptions;

        if ($this->hasError) {
            $this->content = false;
        }

        return $this;
    }

    protected function reset(): self
    {
        $this->resources = [];
        $this->resourceIds = [];
        $this->resource = null;
        $this->query = [];
        $this->output = null;
        $this->options = [];
        $this->resourceType = null;
        $this->isOutput = false;
        $this->isSingle = false;
        $this->isId = false;
        $this->isQuery = false;
        $this->hasError = false;
        $this->content = null;
        return $this;
    }

    /**
     * Save the content to the handle.
     */
    abstract protected function process(): self;

    protected function initializeOutput(): self
    {
        $file = $this->isOutput ? $this->output : 'php://temp';

        $this->handle = fopen($file, 'w+');
        if (!$this->handle) {
            $this->hasError = true;
            $this->logger->err(
                'Unable to open output: {error}.', // @translate
                ['error' => error_get_last()['message'] ?? 'unknown error']
            );
        }
        return $this;
    }

    protected function finalizeOutput(): self
    {
        if (!$this->handle) {
            $this->hasError = true;
            return $this;
        }
        if ($this->isOutput) {
            fclose($this->handle);
            return $this;
        }
        rewind($this->handle);
        $this->content = stream_get_contents($this->handle);
        fclose($this->handle);
        return $this;
    }

    /**
     * Write the content into output when it is not filled with the formatter.
     * The content is removed.
     */
    protected function toOutput(): self
    {
        if (!$this->isOutput || $this->hasError) {
            return $this;
        }

        $this->size = file_put_contents($this->output, $this->content);
        if ($this->size === false) {
            $this->hasError = true;
            $this->logger->err(
                'Unable to save output to file: {error}.', // @translate
                ['error' => error_get_last()['message'] ?? 'unknown error']
            );
        }
        $this->content = null;
        return $this;
    }

    protected function mapApiResourceToJsonResourceType($resourceType): ?string
    {
        $mapping = [
            // Core.
            'users' => 'o:User',
            'vocabularies' => 'o:Vocabulary',
            'resource_classes' => 'o:ResourceClass',
            'resource_templates' => 'o:ResourceTemplate',
            'properties' => 'o:Property',
            'items' => 'o:Item',
            'media' => 'o:Media',
            'item_sets' => 'o:ItemSet',
            'digital_objects' => 'o:DigitalObject',
            'modules' => 'o:Module',
            'sites' => 'o:Site',
            'site_pages' => 'o:SitePage',
            'jobs' => 'o:Job',
            'resources' => 'o:Resource',
            'assets' => 'o:Asset',
            'api_resources' => 'o:ApiResource',
            // Modules.
            'annotations' => 'oa:Annotation',
        ];
        return $mapping[$resourceType] ?? null;
    }

    protected function getFilename($resourceType, $extension, $resourceId = null): string
    {
        return ($_SERVER['SERVER_NAME'] ?? 'omeka')
            . '-' . $resourceType
            . ($resourceId ? '-' . $resourceId : '')
            . '-' . date('Ymd-His')
            . '.' . $extension;
    }

    protected function createDir(string $dirPath): bool
    {
        if (is_dir($dirPath)) {
            return is_writeable($dirPath);
        }
        if (is_file($dirPath)) {
            return false;
        }
        if ($dirPath !== realpath($dirPath)) {
            return false;
        }
        return (bool) @mkdir($dirPath, 0775, true);
    }

    /**
     * Map JSON resource type to API resource name.
     *
     * This method provides compatibility with traits that use mapResourceTypeToApiResource().
     */
    protected function mapResourceTypeToApiResource($jsonResourceType): ?string
    {
        $mapping = [
            // Core.
            'o:User' => 'users',
            'o:Vocabulary' => 'vocabularies',
            'o:ResourceClass' => 'resource_classes',
            'o:ResourceTemplate' => 'resource_templates',
            'o:Property' => 'properties',
            'o:Item' => 'items',
            'o:Media' => 'media',
            'o:ItemSet' => 'item_sets',
            'o:Module' => 'modules',
            'o:Site' => 'sites',
            'o:SitePage' => 'site_pages',
            'o:Job' => 'jobs',
            'o:Resource' => 'resources',
            'o:Asset' => 'assets',
            'o:ApiResource' => 'api_resources',
            // Modules.
            'oa:Annotation' => 'annotations',
        ];
        return $mapping[$jsonResourceType] ?? null;
    }

    /**
     * Map JSON resource type to human-readable text.
     *
     * This method provides compatibility with traits that use mapResourceTypeToText().
     */
    protected function mapResourceTypeToText($jsonResourceType): ?string
    {
        $mapping = [
            // Core.
            'o:User' => 'users',
            'o:Vocabulary' => 'vocabularies',
            'o:ResourceClass' => 'resource classes',
            'o:ResourceTemplate' => 'resource templates',
            'o:Property' => 'properties',
            'o:Item' => 'items',
            'o:Media' => 'media',
            'o:ItemSet' => 'item sets',
            'o:Module' => 'modules',
            'o:Site' => 'sites',
            'o:SitePage' => 'site pages',
            'o:Job' => 'jobs',
            'o:Resource' => 'resources',
            'o:Asset' => 'assets',
            'o:ApiResource' => 'api resources',
            // Modules.
            'oa:Annotation' => 'annotations',
        ];
        return $mapping[$jsonResourceType] ?? null;
    }
}
