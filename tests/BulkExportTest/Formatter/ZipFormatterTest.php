<?php declare(strict_types=1);

namespace BulkExportTest\Formatter;

use BulkExport\Exception\OutputException;
use BulkExport\Formatter\Zip;
use BulkExportTest\BulkExportTestTrait;
use Omeka\Test\AbstractHttpControllerTestCase;

/**
 * Direct output of the files of the media as a zip.
 */
class ZipFormatterTest extends AbstractHttpControllerTestCase
{
    use BulkExportTestTrait;

    /**
     * @var string[]
     */
    protected $tempFiles = [];

    /**
     * @var int|null
     */
    protected $siteId;

    public function setUp(): void
    {
        parent::setUp();
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('Requires php extension zip.');
        }
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        if ($this->siteId) {
            $this->getServiceLocator()->get('Omeka\ApiManager')->delete('sites', $this->siteId);
        }
        $this->cleanupResources();
        parent::tearDown();
    }

    /**
     * Create an item with a tiff and a pdf backed by fake files.
     */
    protected function createItemWithFiles(): array
    {
        $html = fn (string $text): array => ['o:ingester' => 'html', 'html' => "<p>$text</p>"];
        $item = $this->createItem([
            'dcterms:title' => [['type' => 'literal', '@value' => 'Zip']],
            'o:media' => [$html('a'), $html('b')],
        ]);
        $connection = $this->getServiceLocator()->get('Omeka\Connection');
        $config = $this->getServiceLocator()->get('Config');
        $basePath = $config['file_store']['local']['base_path'] ?: (OMEKA_PATH . '/files');
        $types = [['tif', 'image/tiff'], ['pdf', 'application/pdf']];
        $mediaIds = [];
        foreach ($item->media() as $index => $media) {
            [$extension, $mediaType] = $types[$index];
            $storageId = 'bulkexport_test_' . $media->id() . '_' . bin2hex(random_bytes(4));
            $connection->executeStatement(
                'UPDATE `media` SET `storage_id` = ?, `extension` = ?, `media_type` = ?, `has_original` = 1 WHERE `id` = ?',
                [$storageId, $extension, $mediaType, $media->id()]
            );
            $filepath = $basePath . '/original/' . $storageId . '.' . $extension;
            @mkdir(dirname($filepath), 0775, true);
            file_put_contents($filepath, $storageId);
            $this->tempFiles[] = $filepath;
            $mediaIds[] = $media->id();
        }
        return [$item->id(), $mediaIds];
    }

    protected function zipEntries(int $itemId, array $options): array
    {
        $output = $this->createTempFile('zip');
        $this->tempFiles[] = $output;
        $formatter = $this->getServiceLocator()->get(\BulkExport\Formatter\Manager::class)->get(Zip::class);
        $formatter->format([$itemId], $output, ['resource_type' => 'items'] + $options)->getContent();
        $zip = new \ZipArchive();
        $zip->open($output);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($entries);
        return $entries;
    }

    /**
     * @group integration
     */
    public function testZipAllFiles(): void
    {
        [$itemId, [$tifId, $pdfId]] = $this->createItemWithFiles();
        $this->assertSame(
            ["original/$itemId/$tifId.tif", "original/$itemId/$pdfId.pdf"],
            $this->zipEntries($itemId, [])
        );
    }

    /**
     * @group integration
     */
    public function testZipCompressionByMediaType(): void
    {
        [$itemId, [$tifId, $pdfId]] = $this->createItemWithFiles();
        file_put_contents($this->tempFiles[0], str_repeat('tiff ', 10000));
        file_put_contents($this->tempFiles[1], str_repeat('pdf ', 10000));
        $this->zipEntries($itemId, []);
        $zip = new \ZipArchive();
        $zip->open(end($this->tempFiles));
        $this->assertSame(\ZipArchive::CM_DEFLATE, $zip->statName("original/$itemId/$tifId.tif")['comp_method']);
        $this->assertSame(\ZipArchive::CM_STORE, $zip->statName("original/$itemId/$pdfId.pdf")['comp_method']);
        $zip->close();
    }

    /**
     * @group integration
     */
    public function testZipFilterByMediaTypeAndExtension(): void
    {
        [$itemId, [$tifId, $pdfId]] = $this->createItemWithFiles();
        $this->assertSame(
            ["original/$itemId/$tifId.tif"],
            $this->zipEntries($itemId, ['zip_media_types' => ['image/*']])
        );
        $this->assertSame(
            ["original/$itemId/$pdfId.pdf"],
            $this->zipEntries($itemId, ['zip_media_types' => ['.PDF']])
        );
    }

    /**
     * @group integration
     */
    public function testZipLimit(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $this->expectException(OutputException::class);
        $this->zipEntries($itemId, ['zip_limit' => 1]);
    }

    /**
     * @group integration
     */
    public function testZipMaxSize(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $this->assertCount(2, $this->zipEntries($itemId, ['zip_max_size' => 1]));
    }

    /**
     * @group integration
     */
    public function testZipMaxSizeExceeded(): void
    {
        [$itemId] = $this->createItemWithFiles();
        file_put_contents($this->tempFiles[0], str_repeat('x', 1048577));
        $this->expectException(OutputException::class);
        $this->zipEntries($itemId, ['zip_max_size' => 1]);
    }

    /**
     * Create a public site with some zip settings.
     */
    protected function createSite(array $settings): string
    {
        $site = $this->getServiceLocator()->get('Omeka\ApiManager')->create('sites', [
            'o:title' => 'Zip',
            'o:slug' => 'zip-test',
            'o:theme' => 'default',
            'o:is_public' => true,
        ])->getContent();
        $this->siteId = $site->id();
        $siteSettings = $this->getServiceLocator()->get('Omeka\Settings\Site');
        $siteSettings->setTargetId($this->siteId);
        foreach ($settings as $name => $value) {
            $siteSettings->set($name, $value);
        }
        return $site->slug();
    }

    /**
     * @group integration
     */
    public function testSiteErrorPage(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $slug = $this->createSite(['bulkexport_zip_limit' => 1]);
        $this->dispatch("/s/$slug/item.zip?id=$itemId");
        $this->assertResponseStatusCode(400);
        $this->assertQueryContentRegex('.bulk-export-output .error', '~more than 1 files~');
    }

    /**
     * @group integration
     */
    public function testSiteCheck(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $slug = $this->createSite(['bulkexport_zip_limit' => 2]);
        $this->dispatch("/s/$slug/item.zip?id=$itemId", 'GET', [], true);
        $json = json_decode($this->getResponse()->getBody(), true);
        $this->assertSame('success', $json['status']);
        $this->assertSame(2, $json['data']['count']);
        $this->assertSame(array_sum(array_map('filesize', $this->tempFiles)), $json['data']['size']);
    }

    /**
     * @group integration
     */
    public function testSiteCheckFail(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $slug = $this->createSite(['bulkexport_zip_limit' => 1]);
        $this->dispatch("/s/$slug/item.zip?id=$itemId", 'GET', [], true);
        $json = json_decode($this->getResponse()->getBody(), true);
        $this->assertSame('fail', $json['status']);
        $this->assertStringContainsString('more than 1 files', $json['data']['message']);
    }

    /**
     * @group integration
     */
    public function testSiteRequireDialog(): void
    {
        [$itemId] = $this->createItemWithFiles();
        $slug = $this->createSite(['bulkexport_zip_require_dialog' => true]);

        $this->dispatch("/s/$slug/item.zip?id=$itemId");
        $this->assertResponseStatusCode(400);
        $this->assertQueryContentRegex('.bulk-export-output .error', '~javascript~');

        $this->reset();
        $this->loginAdmin();
        $this->dispatch("/s/$slug/item.zip?id=$itemId&bulkexport_token=" . str_repeat('0', 32));
        $this->assertResponseStatusCode(400);

        $this->reset();
        $this->loginAdmin();
        $this->dispatch("/s/$slug/item.zip?id=$itemId", 'GET', [], true);
        $json = json_decode($this->getResponse()->getBody(), true);
        $this->assertSame('success', $json['status']);
        $this->assertMatchesRegularExpression('~[?&]bulkexport_token=[0-9a-f]{32}$~', $json['data']['url']);
    }
}
