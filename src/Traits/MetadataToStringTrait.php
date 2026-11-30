<?php declare(strict_types=1);

namespace BulkExport\Traits;

use Omeka\Api\Representation\AbstractRepresentation;
use Omeka\Api\Representation\AbstractResourceEntityRepresentation;
use Omeka\Api\Representation\AbstractResourceRepresentation;
use Omeka\Api\Representation\ValueRepresentation;

trait MetadataToStringTrait
{
    /**
     * Get the list of string representations of any metadata.
     *
     * Portion of code similar in module Oai-Pmh repository.
     * @see \OaiPmhRepository\OaiPmh\Metadata\AbstractMetadata::formatValue()
     *
     * @param AbstractResourceRepresentation $resource
     * @param string $metadata It can be a key of the json-serialized resource,
     * or a specific key used by some formatters.
     * @param array $params Params are merged with options. Managed params are:
     * - only_first: if set, only the first value will be fetched for properties.
     * - format_fields: "name" (default) or "label" (not used here for now).
     * - format_fields_labels: empty array (not used here for now).
     * - format_generic: "html" or raw value.
     * - format_resource: may be "url_title", "url", "title", "id", "identifier"
     *   (with the property set below), "identifier_id", or id. Default is
     *   "url_title".
     * - format_resource_property: if resource hasn't this term, the id is used.
     * - format_uri: May be "uri_label" (default), "uri", "html", "label_uri",
     *   "label".
     * @return array Always an array, even for single metadata. The caller knows
     * what to do with it.
     */
    protected function stringMetadata(AbstractResourceRepresentation $resource, $metadata, array $params = []): array
    {
        if (empty($params)) {
            $params = $this->options;
        } else {
            $params += $this->options;
        }

        switch ($metadata) {
            // All resources.
            case 'o:id':
                return [$resource->id()];
            case 'url':
                // Should be enough, but CleanUrl needs the site slug.
                // return [$resource->url(null, true)];
                return $this->isAdminRequest()
                    ? [$resource->adminUrl(null, true)]
                    // Need site slug, but no background job in public.
                    : [$resource->siteUrl(null, true)];
            case 'resource_type':
                return [$this->labelResource($resource)];
            case 'o:resource_template':
                $resourceTemplate = $resource->resourceTemplate();
                return $resourceTemplate ? [$resourceTemplate->label()] : [''];
            case 'o:resource_class':
                $resourceClass = $resource->resourceClass();
                return $resourceClass ? [$resourceClass->term()] : [''];
            case 'o:is_public':
                return method_exists($resource, 'isPublic')
                    ? $resource->isPublic() ? ['true'] : ['false']
                    : [];
            case 'o:is_open':
                return method_exists($resource, 'isOpen')
                    ? $resource->isOpen() ? ['true'] : ['false']
                    : [];
            case 'o:owner/o:id':
                $owner = $resource->owner();
                return $owner ? [$owner->id()] : [''];
            case 'o:owner':
            case 'o:owner/o:email':
                $owner = $resource->owner();
                return $owner ? [$owner->email()] : [''];

            // Item set for item.
            case 'o:item_set/o:id':
                return $resource->resourceName() === 'items'
                    ? $this->extractResourceIds($resource->itemSets())
                    : [];
            case 'o:item_set/dcterms:identifier':
            case 'o:item_set/dcterms:title':
                return $resource->resourceName() === 'items'
                    ? $this->extractFirstValueOfResources($resource->itemSets(), $metadata)
                    : [];

            // Media for item.
            case 'o:media/o:id':
                return $resource->resourceName() === 'items'
                    ? $this->extractResourceIds($resource->media())
                    : [];
            case 'o:media/file':
            case 'o:media/filename':
            case 'o:media/url':
                $result = [];
                if ($resource->resourceName() === 'items') {
                    /** @var \Omeka\Api\Representation\MediaRepresentation $media */
                    foreach ($resource->media() as $media) {
                        $originalUrl = $media->originalUrl();
                        if ($originalUrl) {
                            $result[] = $originalUrl;
                        }
                    }
                } elseif ($resource->resourceName() === 'media') {
                    $originalUrl = $resource->originalUrl();
                    if ($originalUrl) {
                        $result[] = $originalUrl;
                    }
                }
                if ($metadata === 'o:media/filename') {
                    $result = array_map('basename', $result);
                }
                return $result;
            case 'o:media/o:source':
                $result = [];
                if ($resource->resourceName() === 'items') {
                    /** @var \Omeka\Api\Representation\MediaRepresentation $media */
                    foreach ($resource->media() as $media) {
                        $source = $media->source();
                        if ($source) {
                            $result[] = $source;
                        }
                    }
                } elseif ($resource->resourceName() === 'media') {
                    $source = $resource->source();
                    if ($source) {
                        $result[] = $source;
                    }
                }
                return $result;
            case 'o:media/dcterms:identifier':
            case 'o:media/dcterms:title':
                return $resource->resourceName() === 'items'
                    ? $this->extractFirstValueOfResources($resource->media(), $metadata)
                    : [];
            case 'o:media/o:media_type':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true)
                    ? [$resource->mediaType()]
                    : [];
            case 'o:media/o:size':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true)
                    ? [$resource->size()]
                    : [];
            case 'o:media/o:original_url':
            case 'o:media/original_url':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true) && $resource->hasOriginal()
                    ? [$resource->originalUrl()]
                    : [];
            case 'o:media/o:thumbnails_url/large':
            case 'o:media/o:thumbnails_url/medium':
            case 'o:media/o:thumbnails_url/square':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true) && $resource->hasThumbnails()
                    ? [$resource->thumbnailUrl(substr($metadata, strrpos($metadata, '/') + 1))]
                    : [];
            case 'o:media/o:filename':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true) && $resource->hasOriginal()
                    ? [$resource->filename()]
                    : [];
            case 'o:media/o:filename/large':
            case 'o:media/o:filename/medium':
            case 'o:media/o:filename/square':
                return in_array($resource->resourceName(), ['media', 'digital_objects'], true) && $resource->hasThumbnails()
                    ? [substr($resource->filename(), 0, strrpos($resource->filename(), '.')) . '.jpg']
                    : [];

            // Asset (thumbnail) for resource.
            case 'o:asset/o:id':
                $thumbnail = $resource->thumbnail();
                return $thumbnail
                    ? [$thumbnail->id()]
                    : [];
            case 'o:asset/o:asset_url':
                $thumbnail = $resource->thumbnail();
                return $thumbnail
                    ? [$thumbnail->assetUrl()]
                    : [];
            case 'o:asset/o:filename':
                $thumbnail = $resource->thumbnail();
                return $thumbnail
                    ? [$thumbnail->filename()]
                    : [];

            // Asset (thumbnail) or primary media for resource.
            case '(o:asset/o:id | o:primary_media/o:id)[1]':
                $first = $resource->thumbnail() ?? $resource->primaryMedia();
                return $first
                    ? [$first->id()]
                    : [];
            case '(o:asset/o:asset_url | o:primary_media/o:original_url)[1]';
            case '(o:asset/o:asset_url | o:primary_media/o:thumbnail_urls/large)[1]':
            case '(o:asset/o:asset_url | o:primary_media/o:thumbnail_urls/medium)[1]':
            case '(o:asset/o:asset_url | o:primary_media/o:thumbnail_urls/square)[1]':
                $asset = $resource->thumbnail();
                if ($asset) {
                    return [$asset->assetUrl()];
                }
                $media = $resource->primaryMedia();
                if (!$media) {
                    return [];
                }
                $mediaUrlType = strtok(substr($metadata, strrpos($metadata, '/') + 1), ')');
                if ($mediaUrlType === 'o:original_url') {
                    return $media->hasOriginal()
                        ? [$media->originalUrl()]
                        : [];
                }
                return $media->hasThumbnails()
                    ? [$media->thumbnaiUrl($mediaUrlType)]
                    : [];
            case '(o:asset/o:filename | o:primary_media/o:filename)[1]':
            case '(o:asset/o:filename | o:primary_media/o:filename/large)[1]':
            case '(o:asset/o:filename | o:primary_media/o:filename/medium)[1]';
            case '(o:asset/o:filename | o:primary_media/o:filename/square)[1]':
                $asset = $resource->thumbnail();
                if ($asset) {
                    return [$asset->filename()];
                }
                $media = $resource->primaryMedia();
                if (!$media) {
                    return [];
                }
                $mediaUrlType = strtok(substr($metadata, strrpos($metadata, '/') + 1), ')');
                $filename = $media->filename();
                if ($mediaUrlType === 'o:filename') {
                    return $media->hasOriginal()
                        ? [$filename]
                        : [];
                }
                return $media->hasThumbnails()
                    ? [substr($filename, 0, strrpos($filename, '.')) . '.jpg']
                    : [];

            // Item for media.
            case 'o:item/o:id':
                return $resource->resourceName() === 'media'
                    ? [$resource->item()->id()]
                    : [];
            case 'o:item/dcterms:identifier':
            case 'o:item/dcterms:title':
                return $resource->resourceName() === 'media'
                    ? $this->extractFirstValueOfResources([$resource->item()], $metadata)
                    : [];

            // Resources linking to this one (JSON-LD @reverse).
            case '@reverse/o:id':
                return $this->subjectResourceIds($resource);
            case '@reverse/dcterms:identifier':
            case '@reverse/dcterms:title':
                $resources = [];
                foreach ($this->subjectResourceIds($resource) as $id) {
                    try {
                        $resources[] = $this->api->read('resources', $id)->getContent();
                    } catch (\Exception $e) {
                    }
                }
                return $this->extractFirstValueOfResources($resources, $metadata);

            // Resources for annotation (target).
            case 'o:resource/o:id':
                /** @var \Annotate\Api\Representation\AnnotationRepresentation $resource*/
                $resourceIds = [];
                foreach ($resource->targets() as $target) {
                    foreach ($target->sources() as $targetSource) {
                        $resourceIds[$targetSource->id()] = $targetSource->id();
                    }
                }
                return array_values(array_unique($resourceIds));
            case 'o:resource/dcterms:identifier':
            case 'o:resource/dcterms:title':
                /** @var \Annotate\Api\Representation\AnnotationRepresentation $resource*/
                $resourceValues = [];
                foreach ($resource->targets() as $target) {
                    $resourceValues[] = $this->extractFirstValueOfResources($target->sources(), $metadata);
                }
                return array_values(array_unique($resourceValues));

            // Bodies and targets of annotations.
            case strpos($metadata, 'oa:hasBody/') === 0:
                return $resource->resourceName() === 'annotations'
                    ? $this->extractFirstValueOfResources($resource->bodies(), $metadata)
                    : [];
            case strpos($metadata, 'oa:hasTarget/') === 0:
                return $resource->resourceName() === 'annotations'
                    ? $this->extractFirstValueOfResources($resource->targets(), $metadata)
                    : [];

            // Properties of the media of items.
            case $this->isMediaPropertyField($metadata):
                $term = substr($metadata, 8);
                if ($resource->resourceName() === 'media') {
                    return $this->stringMetadata($resource, $term, $params);
                } elseif ($resource->resourceName() !== 'items') {
                    return [];
                }
                $values = [];
                foreach ($resource->media() as $media) {
                    $values = array_merge($values, $this->stringMetadata($media, $term, $params));
                }
                return $values;

            // Module HistoryLog.
            case 'operation':
                return $this->lastOperation($resource);

            // Module Persistent Identifiers.
            case 'o:pid':
                return $resource->resourceName() === 'items'
                    ? $this->persistentIdentifier($resource->id())
                    : [];

            // Module Folksonomy.
            case 'o-module-folksonomy:tag':
                $json = $resource->jsonSerialize();
                $tags =  empty($json['o-module-folksonomy:tag'])
                    ? []
                    : array_map(fn ($v) => $v->name(), $json['o-module-folksonomy:tag']);
                return $tags;

            // All properties for all resources.
            default:
                if (empty($params['only_first'])) {
                    /** @var \Omeka\Api\Representation\ValueRepresentation[] $vv */
                    $vv = $resource->value($metadata, ['all' => true]);
                } else {
                    /** @var \Omeka\Api\Representation\ValueRepresentation[] $vv */
                    $vv = $resource->value($metadata, ['default' => false]);
                    $vv = $vv ? [$vv] : [];
                }
                // Values are converted by reference.
                foreach ($vv as &$v) {
                    $dataType = $v->type();
                    $mainType = $this->easyMeta->dataTypeMain($dataType);
                    switch ($dataType) {
                        case 'resource':
                        case $mainType === 'resource':
                            $v = $this->stringifyResource($v->valueResource(), $params);
                            break;
                        case 'uri':
                        case $mainType === 'uri':
                            $v = $this->stringifyUri($v, $params);
                            break;
                        // Module NumericDataType.
                        case substr($dataType, 0, 8) === 'numeric:':
                        // Module DataTypeRdf.
                        case 'xml':
                        // Module RdfDatatype (deprecated).
                        case 'rdf:XMLLiteral':
                        case 'xsd:date':
                        case 'xsd:dateTime':
                        case 'xsd:decimal':
                        case 'xsd:gDay':
                        case 'xsd:gMonth':
                        case 'xsd:gMonthDay':
                        case 'xsd:gYear':
                        case 'xsd:gYearMonth':
                        case 'xsd:time':
                            $v = (string) $v;
                            break;
                        case 'integer':
                        case 'xsd:integer':
                            $v = (int) $v->value();
                            break;
                        case 'boolean':
                        case 'xsd:boolean':
                            $v = $v->value() ? 'true' : 'false';
                            break;
                        case 'html':
                        case 'rdf:HTML':
                            $v = $this->asHtmlWithoutEvent($v);
                            break;
                        case 'literal':
                        // case $baseType === 'literal':
                        default:
                            // The output for value resource should be managed separately.
                            // Furthermore, it is not stringifiable as api.
                            // Normally, no value resource here.
                            $vr = $v->valueResource();
                            if ($vr) {
                                $v = $this->stringifyResource($vr, $params);
                            } else {
                                $v = $params['format_generic'] === 'html'
                                    ? $this->asHtmlWithoutEvent($v)
                                    : (string) $v;
                            }
                            break;
                    }
                }
                unset($v);
                return $vv;
        }
    }

    protected function stringifyUri(ValueRepresentation $value, array $params): string
    {
        switch ($params['format_uri']) {
            case 'uri':
                $v = (string) $value->uri();
                break;
            case 'html':
                $v = $this->asHtmlWithoutEvent($value);
                break;
            case 'label':
                $v = trim($value->value() ?? '');
                break;
            case 'label_uri':
                $v = trim($value->value() ?? '');
                $v = strlen($v) ? $v : $value->uri();
                break;
            case 'uri_label':
            default:
                $v = trim($value->uri() . ' ' . $value->value());
                break;
        }
        return $v;
    }

    protected function stringifyResource(?AbstractResourceEntityRepresentation $resource, array $params): string
    {
        if (!$resource) {
            return '';
        }
        switch ($params['format_resource']) {
            case 'id':
                $v = (string) $resource->id();
                break;
            case 'identifier':
                $v = (string) $resource->value($params['format_resource_property']);
                break;
            case 'identifier_id':
                $v = (string) $resource->value($params['format_resource_property'], ['default' => $resource->id()]);
                break;
            case 'title':
                $v = $resource->displayTitle('[#' . $resource->id() . ']');
                break;
            case 'url':
                $v = $this->isAdminRequest()
                    ? $resource->adminUrl(null, true)
                    : (empty($params['site_slug']) ? $resource->apiUrl() : $resource->siteUrl($params['site_slug'], true));
                break;
            case 'url_title':
            default:
                $vUrl = $this->isAdminRequest()
                    ? $resource->adminUrl(null, true)
                    : (empty($params['site_slug']) ? $resource->apiUrl() : $resource->siteUrl($params['site_slug'], true));
                $vTitle = $resource->displayTitle('');
                $v = $vUrl . (strlen($vTitle) ? ' ' . $vTitle : '');
                break;
        }
        return $v;
    }

    /**
     * Return the id of all resources.
     *
     * @param AbstractResourceRepresentation[] $resources
     * @return array
     */
    protected function extractResourceIds(array $resources): array
    {
        return array_map(function ($v) {
            return $v->id();
        }, $resources);
    }

    /**
     * Get the persistent identifier of an item (module Persistent Identifiers).
     *
     * The table is read directly: an item has one pid at most, and the module
     * does not add it to the item representation.
     */
    protected function persistentIdentifier(int $itemId): array
    {
        if (!class_exists('PersistentIdentifiers\Module', false)) {
            return [];
        }
        $pid = $this->services->get('Omeka\Connection')
            ->fetchOne('SELECT `pid` FROM `pid_item` WHERE `item_id` = ?', [$itemId]);
        return is_string($pid) && $pid !== '' ? [$pid] : [];
    }

    /**
     * Get the last operation on the resource logged by module History Log.
     *
     * Operations "import" and "export" are converted into "create" and
     * "update".
     */
    protected function lastOperation(AbstractResourceRepresentation $resource): array
    {
        if (!class_exists('HistoryLog\Module', false)) {
            return [];
        }
        $operations = $this->api->search('history_events', [
            'entity_name' => $resource->resourceName(),
            'entity_id' => $resource->id(),
            'sort_by' => 'id',
            'sort_order' => 'desc',
            'limit' => 1,
        ], ['returnScalar' => 'operation'])->getContent();
        $operation = reset($operations);
        if (!$operation) {
            return [];
        }
        return [['import' => 'create', 'export' => 'update'][$operation] ?? $operation];
    }

    /**
     * Get the ids of the resources that link to the resource, without
     * duplicates.
     *
     * Visibility is managed by the doctrine filter of the current user.
     */
    protected function subjectResourceIds(AbstractResourceRepresentation $resource): array
    {
        if (!$resource instanceof AbstractResourceEntityRepresentation) {
            return [];
        }
        $entity = $this->services->get('Omeka\EntityManager')
            ->find(\Omeka\Entity\Resource::class, $resource->id());
        if (!$entity) {
            return [];
        }
        $rows = $this->services->get('Omeka\ApiAdapterManager')
            ->get($resource->resourceName())
            ->getSubjectValuesSimple($entity);
        return array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
    }

    /**
     * Return the first value of the property of all resources.
     *
     * @param \Omeka\Api\Representation\AbstractResourceEntityRepresentation[] $resources
     * @param string $metadata The full metadata, with a term, like
     *   "o:item_set/dcterms:title" or "o:resource[dcterms:title]".
     * @return array
     */
    protected function extractFirstValueOfResources(array $resources, $metadata): array
    {
        $result = [];
        $term = strpos($metadata, '[') === false
            ? substr($metadata, strrpos($metadata, '/') + 1)
            : trim(substr($metadata, strpos($metadata, '[') + 1), '[] ');
        foreach ($resources as $resource) {
            $value = $resource->value($term);
            if ($value) {
                // The value should be a string.
                $v = $value->uri();
                if (!is_string($v)) {
                    $v = $value->valueResource();
                    $v = $v ? $v->id() : $value->value();
                }
                $result[] = $v;
            }
        }
        return $result;
    }

    protected function labelResource(AbstractRepresentation $representation): string
    {
        $class = get_class($representation);
        $mapping = [
            // Core.
            \Omeka\Api\Representation\UserRepresentation::class => 'User',
            \Omeka\Api\Representation\VocabularyRepresentation::class => 'Vocabulary',
            \Omeka\Api\Representation\ResourceClassRepresentation::class => 'Resource class',
            \Omeka\Api\Representation\ResourceTemplateRepresentation::class => 'Resource template',
            \Omeka\Api\Representation\PropertyRepresentation::class => 'Property',
            \Omeka\Api\Representation\ItemRepresentation::class => 'Item',
            \Omeka\Api\Representation\MediaRepresentation::class => 'Media',
            \Omeka\Api\Representation\ItemSetRepresentation::class => 'Item set',
            \Omeka\Api\Representation\ModuleRepresentation::class => 'Module',
            \Omeka\Api\Representation\SiteRepresentation::class => 'Site',
            \Omeka\Api\Representation\SitePageRepresentation::class => 'Site page',
            \Omeka\Api\Representation\JobRepresentation::class => 'Job',
            \Omeka\Api\Representation\ResourceReference::class => 'Resource',
            \Omeka\Api\Representation\AssetRepresentation::class => 'Asset',
            \Omeka\Api\Representation\ApiResourceRepresentation::class => 'Api resource',
            // Modules.
            \Annotate\Api\Representation\AnnotationRepresentation::class => 'Annotation',
        ];
        return $mapping[$class]
            ?? strtr(substr($class, strrpos($class, '\\') + 1), ['Representation' => '']);
    }

    protected function isAdminRequest(): bool
    {
        static $isAdminRequest;
        return $isAdminRequest
            ?? $isAdminRequest = $this->services->get('Omeka\Status')->isAdminRequest();
    }

    /**
     * Get a value like method asHtml() but without triggering event "rep.value.html".
     *
     * This is useful in particular for modules AdvancedResourceTemplate,
     * MetadataBrowse and RedactValues.
     *
     * @see \Omeka\Api\Representation\ValueRepresentation::asHtml()
     */
    protected function asHtmlWithoutEvent(ValueRepresentation $value): string
    {
        return $this->dataTypeManager
            ->get($value->type())
            ->render($this->viewRenderer, $value);
    }
}
