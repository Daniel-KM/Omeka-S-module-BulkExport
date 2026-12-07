<?php declare(strict_types=1);

namespace BulkExport;

$conf = [
    'service_manager' => [
        'factories' => [
            Formatter\Manager::class => Service\FormatterManagerFactory::class,
        ],
    ],
    'entity_manager' => [
        'mapping_classes_paths' => [
            dirname(__DIR__) . '/src/Entity',
        ],
        'proxy_paths' => [
            dirname(__DIR__) . '/data/doctrine-proxies',
        ],
    ],
    'api_adapters' => [
        'invokables' => [
            'bulk_exporters' => Api\Adapter\ExporterAdapter::class,
            'bulk_exports' => Api\Adapter\ExportAdapter::class,
            'bulk_shapers' => Api\Adapter\ShaperAdapter::class,
        ],
    ],
    'view_manager' => [
        'template_path_stack' => [
            dirname(__DIR__) . '/view',
        ],
        'controller_map' => [
            Controller\Admin\BulkExportController::class => 'bulk/admin/bulk-export',
            Controller\Admin\ExportController::class => 'bulk/admin/export',
            Controller\Admin\ExporterController::class => 'bulk/admin/exporter',
            Controller\Admin\ShaperController::class => 'bulk/admin/shaper',
        ],
    ],
    'view_helpers' => [
        'invokables' => [
            'bulkExport' => View\Helper\BulkExport::class,
        ],
        'factories' => [
            'bulkExporters' => Service\ViewHelper\BulkExportersFactory::class,
        ],
    ],
    'form_elements' => [
        'invokables' => [
            Form\ExporterDeleteForm::class => Form\ExporterDeleteForm::class,
            Form\ExporterStartForm::class => Form\ExporterStartForm::class,
            Form\ShaperDeleteForm::class => Form\ShaperDeleteForm::class,
            Form\Formatter\CsvConfigForm::class => Form\Formatter\CsvConfigForm::class,
            Form\Formatter\SpreadsheetConfigForm::class => Form\Formatter\SpreadsheetConfigForm::class,
            Form\Formatter\FieldsConfigForm::class => Form\Formatter\FieldsConfigForm::class,
            Form\Formatter\FieldsJsonConfigForm::class => Form\Formatter\FieldsJsonConfigForm::class,
        ],
        'factories' => [
            Form\ExporterForm::class => Service\Form\ExporterFormFactory::class,
            Form\SettingsFieldset::class => Service\Form\SettingsFieldsetFactory::class,
            Form\SiteSettingsFieldset::class => Service\Form\SiteSettingsFieldsetFactory::class,
            Form\ShaperConfigFieldset::class => Service\Form\ShaperConfigFieldsetFactory::class,
        ],
    ],
    'resource_page_block_layouts' => [
        'invokables' => [
            'bulkExport' => Site\ResourcePageBlockLayout\BulkExport::class,
            'bulkExportButton' => Site\ResourcePageBlockLayout\BulkExportButton::class,
            'bulkExportSearch' => Site\ResourcePageBlockLayout\BulkExportSearch::class,
            'bulkExportSearchButton' => Site\ResourcePageBlockLayout\BulkExportSearchButton::class,
        ],
    ],
    'controllers' => [
        // Class is not used as key, since it's set dynamically by sub-route
        // and it should be available in acl (so alias is mapped later).
        // TODO Find a way to keep class as main key as usual.
        'invokables' => [
            'BulkExport\Controller\Admin\BulkExport' => Controller\Admin\BulkExportController::class,
            'BulkExport\Controller\Admin\Export' => Controller\Admin\ExportController::class,
            'BulkExport\Controller\Admin\Exporter' => Controller\Admin\ExporterController::class,
            'BulkExport\Controller\Admin\Shaper' => Controller\Admin\ShaperController::class,
            'BulkExport\Controller\Output' => Controller\OutputController::class,
        ],
        'factories' => [
            // Api (examples: /api/items.ods, /api/item/151.odt).
            // ApiLocal (examples: /api-local/items.ods, /api-local/item/151.odt).
            // In the Omeka routes, the controller of the Api is already built,
            // so create a fake alias.
            'BulkExport\Controller\Omeka\Controller\Api' => Service\Controller\ApiControllerFactory::class,
            'BulkExport\Controller\Omeka\Controller\ApiLocal' => Service\Controller\ApiControllerFactory::class,
        ],
        // The aliases simplify the routing, the url assembly and allows to support module Clean url.
        'aliases' => [
            // Views (examples: /admin/item.ods, /s/fr/151.ods).
            'BulkExport\Controller\Item' => Controller\OutputController::class,
            'BulkExport\Controller\ItemSet' => Controller\OutputController::class,
            'BulkExport\Controller\Media' => Controller\OutputController::class,
            'BulkExport\Controller\Resource' => Controller\OutputController::class,
            'BulkExport\Controller\Annotation' => Controller\OutputController::class,
            'BulkExport\Controller\CleanUrlController' => Controller\OutputController::class,
        ],
    ],
    'controller_plugins' => [
        'factories' => [
            'exportFormatter' => Service\ControllerPlugin\ExportFormatterFactory::class,
        ],
    ],
    'router' => [
        'routes' => [
            'site' => [
                'child_routes' => [
                    // These routes allow to have a url compatible with Clean url.
                    'resource' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                        'action' => 'browse',
                                    ],
                                    'defaults' => [
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                        'action' => 'browse',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'resource-id' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                        'action' => 'show',
                                    ],
                                    'defaults' => [
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                        'action' => 'show',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    // These routes allow to create url without the action,
                    // but the routing matches main child routes.
                    'resource-output' => [
                        'type' => \Laminas\Router\Http\Segment::class,
                        'options' => [
                            'route' => '/:controller:.:format',
                            'constraints' => [
                                'controller' => 'resource|item-set|item|media|annotation',
                                'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                'action' => 'browse',
                            ],
                            'defaults' => [
                                '__NAMESPACE__' => 'BulkExport\Controller',
                                'action' => 'browse',
                            ],
                        ],
                    ],
                    'resource-output-id' => [
                        'type' => \Laminas\Router\Http\Segment::class,
                        'options' => [
                            'route' => '/:controller/:id:.:format',
                            'constraints' => [
                                'controller' => 'resource|item-set|item|media|annotation',
                                'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                'id' => '\d+',
                                'action' => 'show',
                            ],
                            'defaults' => [
                                '__NAMESPACE__' => 'BulkExport\Controller',
                                'action' => 'show',
                            ],
                        ],
                    ],
                ],
            ],
            'admin' => [
                'child_routes' => [
                    'bulk-export' => [
                        'type' => \Laminas\Router\Http\Literal::class,
                        'options' => [
                            'route' => '/bulk-export',
                            'defaults' => [
                                '__NAMESPACE__' => 'BulkExport\Controller\Admin',
                                '__ADMIN__' => true,
                                'controller' => 'BulkExport',
                                'action' => 'index',
                            ],
                        ],
                        // TODO Check if these routes are still needed.
                        'may_terminate' => true,
                        'child_routes' => [
                            'default' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '/:controller[/:action]',
                                    'constraints' => [
                                        'controller' => '[a-zA-Z][a-zA-Z0-9_-]*',
                                        'action' => '[a-zA-Z][a-zA-Z0-9_-]*',
                                    ],
                                    'defaults' => [
                                        'action' => 'index',
                                    ],
                                ],
                            ],
                            'id' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '/:controller/:id[/:action]',
                                    'constraints' => [
                                        'controller' => '[a-zA-Z][a-zA-Z0-9_-]*',
                                        'action' => '[a-zA-Z][a-zA-Z0-9_-]*',
                                        'id' => '\d+',
                                    ],
                                    'defaults' => [
                                        'action' => 'show',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    // These routes allow to have a url compatible with Clean url.
                    'default' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                        'action' => 'browse',
                                    ],
                                    'defaults' => [
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                        'action' => 'browse',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'id' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                        'action' => 'show',
                                    ],
                                    'defaults' => [
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                        'action' => 'show',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    // These routes allow to have a url without the action.
                    'resource-output' => [
                        'type' => \Laminas\Router\Http\Segment::class,
                        'options' => [
                            'route' => '/:controller:.:format',
                            'constraints' => [
                                'controller' => 'resource|item-set|item|media|annotation',
                                'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                'action' => 'browse',
                            ],
                            'defaults' => [
                                '__NAMESPACE__' => 'BulkExport\Controller',
                                'action' => 'browse',
                            ],
                        ],
                    ],
                    'resource-output-id' => [
                        'type' => \Laminas\Router\Http\Segment::class,
                        'options' => [
                            'route' => '/:controller/:id:.:format',
                            'constraints' => [
                                'controller' => 'resource|item-set|item|media|annotation',
                                'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                'id' => '\d+',
                                'action' => 'show',
                            ],
                            'defaults' => [
                                '__NAMESPACE__' => 'BulkExport\Controller',
                                'action' => 'show',
                            ],
                        ],
                    ],
                ],
            ],
            'api' => [
                // The controller of the api is defined statically.
                // 'controller' => 'Omeka\Controller\Api',
                'child_routes' => [
                    'default' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'controller' => 'resources|item_sets|items|media|annotations',
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                    ],
                                    'defaults' => [
                                        // Don't set default action: it is a rest route.
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'api-local' => [
                // The controller of the api is defined statically.
                // The type and the options are added for compatibility with Omeka S < v4.1,
                // in particular to avoid an issue during upgrade.
                'child_routes' => [
                    'default' => [
                        'may_terminate' => true,
                        'child_routes' => [
                            'output' => [
                                'type' => \Laminas\Router\Http\Segment::class,
                                'options' => [
                                    'route' => '.:format',
                                    'constraints' => [
                                        'controller' => 'resources|item_sets|items|media|annotations',
                                        'format' => 'csv|geojson|json-ld|json-table|json|list\.txt|ods|odt|tsv|txt|zip',
                                    ],
                                    'defaults' => [
                                        // Don't set default action: it is a rest route.
                                        '__NAMESPACE__' => 'BulkExport\Controller',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'translator' => [
        'translation_file_patterns' => [
            [
                'type' => \Laminas\I18n\Translator\Loader\Gettext::class,
                'base_dir' => dirname(__DIR__) . '/language',
                'pattern' => '%s.mo',
                'text_domain' => null,
            ],
        ],
    ],
    // TODO Merge bulk navigation and route with module BulkImport (require a main page?).
    'navigation' => [
        'AdminModule' => [
            'bulk-export' => [
                'label' => 'Bulk Export', // @translate
                'route' => 'admin/bulk-export/default',
                'controller' => 'bulk-export',
                'resource' => 'BulkExport\Controller\Admin\BulkExport',
                'class' => 'o-icon- fa-cloud-download-alt',
                'pages' => [
                    [
                        'label' => 'Dashboard', // @translate
                        'route' => 'admin/bulk-export/default',
                        'controller' => 'bulk-export',
                        'resource' => 'BulkExport\Controller\Admin\BulkExport',
                        'pages' => [
                            [
                                'route' => 'admin/bulk-export/id',
                                'controller' => 'exporter',
                                'visible' => false,
                            ],
                        ],
                    ],
                    [
                        'label' => 'Past Exports', // @translate
                        'route' => 'admin/bulk-export/default',
                        'controller' => 'export',
                        'action' => 'browse',
                        'pages' => [
                            [
                                'route' => 'admin/bulk-export/id',
                                'controller' => 'export',
                                'visible' => false,
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'BulkExport' => [
            [
                'label' => 'Params', // @translate
                'route' => 'admin/bulk-export/id',
                'controller' => 'export',
                'action' => 'show',
                'useRouteMatch' => true,
            ],
            [
                'label' => 'Logs', // @translate
                'route' => 'admin/bulk-export/id',
                'controller' => 'export',
                'action' => 'logs',
                'useRouteMatch' => true,
            ],
        ],
    ],
    // TODO Rss/Atom feeds.
    // TODO Rename the key "fomatters" as "exporters" or genericize.
    'formatters' => [
        'factories' => [
            Formatter\Csv::class => Service\PluginManagerFactory::class,
            Formatter\GeoJson::class => Service\PluginManagerFactory::class,
            Formatter\Json::class => Service\PluginManagerFactory::class,
            Formatter\JsonLd::class => Service\PluginManagerFactory::class,
            Formatter\JsonTable::class => Service\PluginManagerFactory::class,
            Formatter\Ods::class => Service\PluginManagerFactory::class,
            Formatter\Odt::class => Service\PluginManagerFactory::class,
            Formatter\TemplateTxt::class => Service\PluginManagerFactory::class,
            Formatter\Tsv::class => Service\PluginManagerFactory::class,
            Formatter\Txt::class => Service\PluginManagerFactory::class,
            Formatter\Zip::class => Service\PluginManagerFactory::class,
        ],
        'aliases' => [
            'csv' => Formatter\Csv::class,
            'geojson' => Formatter\GeoJson::class,
            'json' => Formatter\Json::class,
            'json-ld' => Formatter\JsonLd::class,
            'json-table' => Formatter\JsonTable::class,
            'list.txt' => Formatter\TemplateTxt::class,
            'ods' => Formatter\Ods::class,
            'odt' => Formatter\Odt::class,
            'tsv' => Formatter\Tsv::class,
            'txt' => Formatter\Txt::class,
            'zip' => Formatter\Zip::class,
        ],
    ],
    // Formatter form classes for admin configuration.
    // Maps formatter aliases to form classes (config and params forms).
    'formatter_forms' => [
        'csv' => [
            'config' => Form\Formatter\CsvConfigForm::class,
            'params' => Form\Formatter\CsvConfigForm::class,
        ],
        'tsv' => [
            'config' => Form\Formatter\CsvConfigForm::class,
            'params' => Form\Formatter\CsvConfigForm::class,
        ],
        'txt' => [
            'config' => Form\Formatter\FieldsConfigForm::class,
            'params' => Form\Formatter\FieldsConfigForm::class,
        ],
        'ods' => [
            'config' => Form\Formatter\SpreadsheetConfigForm::class,
            'params' => Form\Formatter\SpreadsheetConfigForm::class,
        ],
        'odt' => [
            'config' => Form\Formatter\SpreadsheetConfigForm::class,
            'params' => Form\Formatter\SpreadsheetConfigForm::class,
        ],
        'geojson' => [
            'config' => Form\Formatter\FieldsJsonConfigForm::class,
            'params' => Form\Formatter\FieldsJsonConfigForm::class,
        ],
        'json-table' => [
            'config' => Form\Formatter\FieldsJsonConfigForm::class,
            'params' => Form\Formatter\FieldsJsonConfigForm::class,
        ],
    ],
    'bulkexport' => [
        'settings' => [
            'bulkexport_limit' => 1000,
            'bulkexport_formatters' => [
                'csv',
                // 'geojson',
                // 'json',
                'json-ld',
                'json-table',
                // 'list.txt',
                'ods',
                // 'odt',
                'tsv',
                'txt',
            ],
            'bulkexport_metadata' => [
                'o:id',
                'o:resource_template',
                'o:resource_class',
                'o:owner',
                'o:is_public',
            ],
            'bulkexport_metadata_size' => 'properties_max_5000',
            'bulkexport_metadata_exclude' => [
                'bibo:content',
                'extracttext:extracted_text',
            ],
            'bulkexport_metadata_exclude_size' => 'properties_min_5000',
            'bulkexport_metadata_shapers' => [],
            'bulkexport_format_fields' => 'name',
            'bulkexport_format_fields_labels' => [],
            'bulkexport_format_generic' => 'string',
            'bulkexport_format_resource' => 'id',
            'bulkexport_format_resource_property' => 'dcterms:identifier',
            'bulkexport_format_uri' => 'uri_label',
            // TODO Check why the option "bulkexport_template" is not configurable.
            'bulkexport_template' => '',
            'bulkexport_separator' => ' | ',
            'bulkexport_value_per_column' => false,
            'bulkexport_column_metadata' => [],
            'bulkexport_zip_require_login' => true,
            'bulkexport_zip_require_dialog' => false,
            'bulkexport_zip_files' => 'original',
            'bulkexport_zip_media_types' => [],
            'bulkexport_zip_limit' => 100,
            'bulkexport_zip_max_size' => 500,
            'bulkexport_zip_files_naming' => 'item_folder',
        ],
        'site_settings' => [
            // Triggered partials are deprecated with new themes. Placements use
            // the format "position/resource" (after/items, browse/items…).
            'bulkexport_placement' => [],
            'bulkexport_limit' => 1000,
            'bulkexport_formatters' => [
                'csv',
                // 'json',
                // 'json-ld',
                'json-table',
                // 'list.txt',
                'ods',
                // 'odt',
                'tsv',
                'txt',
            ],
            'bulkexport_metadata' => [
                'id',
                'url',
                'o:resource_class',
            ],
            'bulkexport_metadata_size' => 'properties_max_500',
            'bulkexport_metadata_exclude' => [
                'o:owner',
                'bibo:content',
                'extracttext:extracted_text',
            ],
            'bulkexport_metadata_exclude_size' => 'properties_min_500',
            'bulkexport_metadata_shapers' => [],
            'bulkexport_format_fields' => 'label',
            'bulkexport_format_fields_labels' => [],
            'bulkexport_format_generic' => 'string',
            'bulkexport_format_resource' => 'id',
            'bulkexport_format_resource_property' => 'dcterms:identifier',
            'bulkexport_format_uri' => 'uri_label',
            'bulkexport_template' => '',
            'bulkexport_separator' => ' | ',
            'bulkexport_value_per_column' => false,
            'bulkexport_column_metadata' => [],
            'bulkexport_zip_require_login' => true,
            'bulkexport_zip_require_dialog' => false,
            'bulkexport_zip_files' => 'original',
            'bulkexport_zip_media_types' => [],
            'bulkexport_zip_limit' => 100,
            'bulkexport_zip_max_size' => 500,
            'bulkexport_zip_files_naming' => 'item_folder',
        ],
    ],
];

// For compatibility with Omeka S < v4.1, add the route for api-local even
// without controller. It avoids an issue during upgrade.
if (version_compare(\Omeka\Module::VERSION, '4.1', '<')) {
    $conf['router']['routes']['api-local']['type'] = \Laminas\Router\Http\Literal::class;
    $conf['router']['routes']['api-local']['options'] = [
        'route' => '/api-local',
        'defaults' => [
            'controller' => 'Omeka\Controller\ApiLocal',
        ],
    ];
    $conf['router']['routes']['api-local']['may_terminate'] = true;
    $conf['router']['routes']['api-local']['child_routes']['default']['type'] = \Laminas\Router\Http\Segment::class;
    $conf['router']['routes']['api-local']['child_routes']['default']['options'] = [
        'route' => '[/:resource[/:id]]',
        'constraints' => [
            'resource' => '[a-zA-Z0-9_-]+',
        ],
    ];
}

return $conf;
