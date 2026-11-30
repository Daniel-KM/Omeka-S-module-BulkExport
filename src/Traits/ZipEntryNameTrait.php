<?php declare(strict_types=1);

namespace BulkExport\Traits;

trait ZipEntryNameTrait
{
    /**
     * Get the name of a file inside the zip.
     *
     * - storage: the stored path, like "original/{storage_id}.{extension}";
     * - item_folder: "original/{item id}/{media id}.{extension}";
     * - item_prefix: "original/{item id}_{media id}.{extension}".
     *
     * The asset attached to an item is named "asset".
     */
    protected function zipEntryName(array $file, string $naming): string
    {
        $path = ltrim((string) $file['file'], '/');
        if (empty($file['item_id']) || !in_array($naming, ['item_folder', 'item_prefix'], true)) {
            return $path;
        }
        $dir = strtok($path, '/');
        $name = empty($file['media_id']) ? 'asset' : (string) $file['media_id'];
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $extension = strlen($extension) ? '.' . $extension : '';
        return $naming === 'item_folder'
            ? $dir . '/' . $file['item_id'] . '/' . $name . $extension
            : $dir . '/' . $file['item_id'] . '_' . $name . $extension;
    }
}
