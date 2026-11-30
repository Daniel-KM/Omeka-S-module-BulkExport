<?php declare(strict_types=1);

namespace BulkExportTest\Formatter;

use BulkExport\Formatter\Csv;
use BulkExportTest\BulkExportTestTrait;
use Omeka\Test\AbstractHttpControllerTestCase;

/**
 * Properties of the media exported with their item.
 */
class MediaPropertiesTest extends AbstractHttpControllerTestCase
{
    use BulkExportTestTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        $this->cleanupResources();
        parent::tearDown();
    }

    protected function exportRows(array $resources, array $metadata): array
    {
        $formatter = $this->getServiceLocator()->get(\BulkExport\Formatter\Manager::class)->get(Csv::class);
        $formatter->format($resources, null, ['resource_type' => 'items', 'metadata' => $metadata]);
        $lines = explode("\n", trim((string) $formatter->getContent(), "\xEF\xBB\xBF\n"));
        return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), $lines);
    }

    /**
     * @group integration
     */
    public function testMediaPropertiesOfItem(): void
    {
        $media = fn (string $description): array => [
            'o:ingester' => 'html',
            'html' => '<p>media</p>',
            'dcterms:description' => [['type' => 'literal', 'property_id' => 4, '@value' => $description]],
        ];
        $item = $this->createItem([
            'dcterms:title' => [['type' => 'literal', '@value' => 'Item']],
            'o:media' => [$media('First'), $media('Second')],
        ]);

        $rows = $this->exportRows([$item], ['o:id', 'o:media/properties']);

        $this->assertSame(['o:id', 'o:media/dcterms:description'], $rows[0]);
        $this->assertSame([(string) $item->id(), 'First | Second'], $rows[1]);
    }
}
