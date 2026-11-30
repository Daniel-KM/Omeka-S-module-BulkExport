<?php declare(strict_types=1);

namespace BulkExport;

// Load the module dependencies when installed as a zip.
// With composer, libraries are stored in omeka vendor/ and the module has none.
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Common may be installed but not registered in autoloader, in particular
// during upgrade. So dynamically register all classes of the module.
if (!defined('COMMON_PSR4_FALLBACK')) {
    foreach ([
        OMEKA_PATH . '/modules/Common/src',
        OMEKA_PATH . '/composer-addons/modules/Common/src',
        dirname(__DIR__) . '/Common/src',
    ] as $commonSrc) {
        if (file_exists($commonSrc . '/TraitModule.php')) {
            define('COMMON_PSR4_FALLBACK', $commonSrc);
            spl_autoload_register(static function ($class): void {
                if (str_starts_with($class, 'Common\\')) {
                    $file = COMMON_PSR4_FALLBACK . '/' . strtr(substr($class, 7), '\\', '/') . '.php';
                    if (file_exists($file)) {
                        require_once $file;
                    }
                }
            });
            break;
        }
    }
}

use Common\Stdlib\PsrMessage;
use Common\TraitModule;
use Laminas\EventManager\Event;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\ModuleManager\ModuleManager;
use Laminas\Mvc\MvcEvent;
use Omeka\Module\AbstractModule;
use Omeka\Module\Exception\ModuleCannotInstallException;

/**
 * Bulk Export.
 *
 * @copyright Daniel Berthereau, 2018-2026
 * @license http://www.cecill.info/licences/Licence_CeCILL_V2.1-en.txt
 */
class Module extends AbstractModule
{
    use TraitModule;

    const NAMESPACE = __NAMESPACE__;

    protected $dependencies = [
        'Log',
    ];

    protected function preInstall(): void
    {
        $services = $this->getServiceLocator();
        $translator = $services->get('MvcTranslator');

        if (!method_exists($this, 'checkModuleActiveVersion') || !$this->checkModuleActiveVersion('Common', '3.4.97')) {
            $message = new \Omeka\Stdlib\Message(
                $translator->translate('The module %1$s should be upgraded to version %2$s or later.'), // @translate
                'Common', '3.4.97'
            );
            throw new \Omeka\Module\Exception\ModuleCannotInstallException((string) $message);
        }

        $errors = [];

        if (PHP_VERSION_ID < 80200) {
            $errors[] = (string) (new PsrMessage(
                'This version of module {module} requires a version of php ≥ {version}.', // @translate
                ['module' => 'BulkExport', 'version' => '8.2']
            ))->setTranslator($translator);
        }

        if (!$this->checkModuleActiveVersion('Log', '3.4.45')) {
            $errors[] = (string) (new PsrMessage(
                'The module {module} should be upgraded to version {version} or later.', // @translate
                ['module' => 'Log', 'version' => '3.4.43']
            ))->setTranslator($translator);
        }

        $config = $services->get('Config');
        $basePath = $config['file_store']['local']['base_path'] ?: (OMEKA_PATH . '/files');

        if (!$this->checkDestinationDir($basePath . '/bulk_export', true)) {
            $errors[] = (string) (new PsrMessage(
                'The directory "{path}" is not writeable.', // @translate
                ['path' => $basePath . '/bulk_export']
            ))->setTranslator($translator);
        }

        if ($errors) {
            throw new ModuleCannotInstallException(implode("\n", $errors));
        }
    }

    protected function postInstall(): void
    {
        $directory = new \RecursiveDirectoryIterator(__DIR__ . '/data/exporters', \RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new \RecursiveIteratorIterator($directory);
        foreach ($iterator as $filepath => $file) {
            $this->installExporter($filepath);
        }

        $missing = array_filter(['dom', 'xml', 'xmlreader', 'zip'], fn ($extension) => !extension_loaded($extension));
        if ($missing) {
            $services = $this->getServiceLocator();
            $message = (new PsrMessage(
                'The php extensions {extensions} are missing: the exports to zip and office formats (ods, odt, xlsx) are unavailable.', // @translate
                ['extensions' => implode(', ', $missing)]
            ))->setTranslator($services->get('MvcTranslator'));
            $services->get('ControllerPluginManager')->get('messenger')->addWarning($message);
        }
    }

    protected function installExporter($filepath, bool $skipFlush = false): void
    {
        // The resource "bulk_exporters" is not available during upgrade.
        require_once __DIR__ . '/src/Entity/Export.php';
        require_once __DIR__ . '/src/Entity/Exporter.php';

        $services = $this->getServiceLocator();
        $entityManager = $services->get('Omeka\EntityManager');

        $user = $services->get('Omeka\AuthenticationService')->getIdentity();

        $data = include $filepath;
        $data['owner'] = $user;
        $entity = new \BulkExport\Entity\Exporter();
        foreach ($data as $key => $value) {
            $method = 'set' . ucfirst($key);
            $entity->$method($value);
        }
        $entityManager->persist($entity);
        if (!$skipFlush) {
            $entityManager->flush();
        }
    }

    protected function preUninstall(): void
    {
        if (!empty($_POST['remove-bulk-exports'])) {
            $config = $this->getServiceLocator()->get('Config');
            $basePath = $config['file_store']['local']['base_path'] ?: (OMEKA_PATH . '/files');
            $this->rmDir($basePath . '/bulk_export');
        }
    }

    public function warnUninstall(Event $event): void
    {
        $view = $event->getTarget();
        $module = $view->vars()->module;
        if ($module->getId() != __NAMESPACE__) {
            return;
        }

        $services = $this->getServiceLocator();
        $t = $services->get('MvcTranslator');
        $config = $services->get('Config');
        $basePath = $config['file_store']['local']['base_path'] ?: (OMEKA_PATH . '/files');

        $html = '<p>';
        $html .= '<strong>';
        $html .= $t->translate('WARNING:'); // @translate
        $html .= '</strong>';
        $html .= '</p>';

        $html .= '<p>';
        $html .= new PsrMessage(
            'All bulk exports will be removed (folder "{folder}").', // @translate
            ['folder' => $basePath . '/bulk_export']
        );
        $html .= '</p>';

        $html .= '<label><input name="remove-bulk-exports" type="checkbox" form="confirmform">';
        $html .= $t->translate('Remove bulk export directory'); // @translate
        $html .= '</label>';

        echo $html;
    }

    public function onBootstrap(MvcEvent $event): void
    {
        parent::onBootstrap($event);

        /**
         * @var \Omeka\Permissions\Acl $acl
         * @see \Omeka\Service\AclFactory
         */
        $services = $this->getServiceLocator();
        $acl = $services->get('Omeka\Acl');

        $roles = $acl->getRoles();
        $backendRoles = array_diff($roles, ['guest', 'guest_private', 'guest_private_site']);
        $baseRoles = array_diff($backendRoles, ['editor', 'site_admin', 'global_admin']);

        $acl
            // Anybody can read stream output from api, local api or views.
            ->allow(
                null,
                ['BulkExport\Controller\Output'],
                ['index', 'browse', 'show']
            )
            ->allow(
                null,
                [
                    'BulkExport\Controller\Omeka\Controller\Api',
                    'BulkExport\Controller\Omeka\Controller\ApiLocal',
                ]
            )

            // Admin part.
            // Any back-end roles can export via background job.
            // User lower than editor can only edit own exporters.
            // Editor and admins can edit all of them.
            // TODO Rights on exports and deletion.
            ->allow(
                $backendRoles,
                ['BulkExport\Controller\Admin\BulkExport']
            )
            ->allow(
                $backendRoles,
                ['BulkExport\Controller\Admin\Exporter'],
                ['add', 'start', 'edit', 'configure', 'delete']
            )
            ->allow(
                $backendRoles,
                ['BulkExport\Controller\Admin\Export'],
                ['browse', 'index', 'show', 'logs', 'download', 'delete-confirm', 'delete']
            )
            ->allow(
                $backendRoles,
                [
                    \BulkExport\Api\Adapter\ExporterAdapter::class,
                    \BulkExport\Api\Adapter\ExportAdapter::class,
                ],
                ['search', 'read', 'create', 'update', 'delete']
            )

            ->allow(
                $baseRoles,
                [
                    \BulkExport\Entity\Exporter::class,
                    \BulkExport\Entity\Export::class,
                ],
                ['create']
            )
            ->allow(
                $baseRoles,
                [
                    \BulkExport\Entity\Exporter::class,
                    \BulkExport\Entity\Export::class,
                ],
                ['read', 'update', 'delete'],
                new \Omeka\Permissions\Assertion\OwnsEntityAssertion
            )

            ->allow(
                ['editor'],
                [
                    \BulkExport\Entity\Exporter::class,
                    \BulkExport\Entity\Export::class,
                ],
                ['create', 'read', 'update']
            )
            ->allow(
                ['editor'],
                [
                    \BulkExport\Entity\Exporter::class,
                    \BulkExport\Entity\Export::class,
                ],
                ['delete'],
                new \Omeka\Permissions\Assertion\OwnsEntityAssertion
            )
        ;
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager): void
    {
        // Append the links to output formats.
        $controllers = [
            'Omeka\Controller\Site\Item',
            'Omeka\Controller\Site\ItemSet',
            'Omeka\Controller\Site\Media',
        ];
        foreach ($controllers as $controller) {
            $sharedEventManager->attach(
                $controller,
                'view.show.after',
                [$this, 'handleViewShowAfter']
            );
            $sharedEventManager->attach(
                $controller,
                'view.browse.after',
                [$this, 'handleViewBrowseAfter']
            );
        }
        $controllers = [
            'Omeka\Controller\Admin\Item',
            'Omeka\Controller\Admin\ItemSet',
            'Omeka\Controller\Admin\Media',
        ];
        foreach ($controllers as $controller) {
            $sharedEventManager->attach(
                $controller,
                'view.show.sidebar',
                [$this, 'handleViewShowAfterAdmin']
            );
            $sharedEventManager->attach(
                $controller,
                'view.details',
                [$this, 'handleViewShowAfterAdmin']
            );
            $sharedEventManager->attach(
                $controller,
                'view.browse.after',
                [$this, 'handleViewBrowseAfterAdmin']
            );
        }

        $sharedEventManager->attach(
            'Selection\Controller\Site\Guest',
            'view.browse.after',
            [$this, 'handleViewBrowseAfterSelection']
        );
        $sharedEventManager->attach(
            'Selection\Controller\Site\Selection',
            'view.browse.after',
            [$this, 'handleViewBrowseAfterSelection']
        );

        $sharedEventManager->attach(
            \Omeka\Form\SettingForm::class,
            'form.add_elements',
            [$this, 'handleMainSettings']
        );
        $sharedEventManager->attach(
            \Omeka\Form\SettingForm::class,
            'form.add_input_filters',
            [$this, 'handleMainSettingsFilters']
        );
        $sharedEventManager->attach(
            \Omeka\Form\SiteSettingsForm::class,
            'form.add_elements',
            [$this, 'handleSiteSettings']
        );
        $sharedEventManager->attach(
            \Omeka\Form\SiteSettingsForm::class,
            'form.add_input_filters',
            [$this, 'handleSiteSettingsFilters']
        );

        // Display a warn before uninstalling.
        $sharedEventManager->attach(
            'Omeka\Controller\Admin\Module',
            'view.details',
            [$this, 'warnUninstall']
        );

        // Add task to EasyAdmin Check and Fix form.
        $sharedEventManager->attach(
            \EasyAdmin\Form\CheckAndFixForm::class,
            'form.add_elements',
            [$this, 'handleEasyAdminCheckAndFixForm']
        );
        $sharedEventManager->attach(
            \EasyAdmin\Controller\Admin\CheckAndFixController::class,
            'easyadmin.job',
            [$this, 'handleEasyAdminJob']
        );
    }

    public function handleMainSettingsFilters(Event $event): void
    {
        $inputFilter = version_compare(\Omeka\Module::VERSION, '4', '<')
            ? $event->getParam('inputFilter')->get('bulkexport')
            : $event->getParam('inputFilter');
        $inputFilter
                ->add([
                    'name' => 'bulkexport_formatters',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_metadata',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_metadata_size',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_metadata_exclude',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_metadata_exclude_size',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_metadata_shapers',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_zip_files',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_zip_media_types',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_zip_limit',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_zip_max_size',
                    'required' => false,
                ])
                ->add([
                    'name' => 'bulkexport_zip_files_naming',
                    'required' => false,
                ]);
        return;
    }

    public function handleSiteSettingsFilters(Event $event): void
    {
        $inputFilter = version_compare(\Omeka\Module::VERSION, '4', '<')
            ? $event->getParam('inputFilter')->get('bulkexport')
            : $event->getParam('inputFilter');
        $inputFilter
            ->add([
                'name' => 'bulkexport_formatters',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_metadata',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_metadata_size',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_metadata_exclude',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_metadata_exclude_size',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_metadata_shapers',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_zip_files',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_zip_media_types',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_zip_limit',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_zip_max_size',
                'required' => false,
            ])
            ->add([
                'name' => 'bulkexport_zip_files_naming',
                'required' => false,
            ]);
    }

    public function handleViewShowAfter(Event $event): void
    {
        // The theme manages the resource page blocks, so the blocks of the
        // module are used instead.
        $currentTheme = $this->getServiceLocator()->get('Omeka\Site\ThemeManager')->getCurrentTheme();
        if (method_exists($currentTheme, 'isConfigurableResourcePageBlocks') && $currentTheme->isConfigurableResourcePageBlocks()) {
            return;
        }
        /**
         * @var \Laminas\View\Renderer\PhpRenderer $view
         * @var \Omeka\Api\Representation\AbstractResourceEntityRepresentation $resource
         */
        $services = $this->getServiceLocator();
        $siteSettings = $services->get('Omeka\Settings\Site');

        // Placements use the format "position/resource" (old themes only).
        $placements = $siteSettings->get('bulkexport_placement', []);
        if (!count($placements)) {
            return;
        }

        $view = $event->getTarget();
        $vars = $view->vars();

        $resource = $vars->offsetGet('resource');
        if (!in_array('after/' . $resource->resourceName(), $placements)) {
            return;
        }

        echo $view->bulkExport($resource, [
            'site' => $vars->offsetGet('site'),
            'heading' => $view->translate('Export'), // @translate
        ]);
    }

    public function handleViewShowAfterAdmin(Event $event): void
    {
        $view = $event->getTarget();
        $vars = $view->vars();
        $resource = $vars->offsetGet('resource');
        echo $view->bulkExport($resource, [
            'template' => 'common/bulk-export-sidebar',
            'heading' => $view->translate('Export'), // @translate
        ]);
    }

    public function handleViewBrowseAfter(Event $event): void
    {
        /**
         * @var \Laminas\View\Renderer\PhpRenderer $view
         * @var \Common\Stdlib\EasyMeta $easyMeta
         */
        $services = $this->getServiceLocator();
        $siteSettings = $services->get('Omeka\Settings\Site');

        // Placements use the format "position/resource" (old themes only).
        $placements = $siteSettings->get('bulkexport_placement', []);
        if (!count($placements)) {
            return;
        }

        $easyMeta = $services->get('Common\EasyMeta');

        $view = $event->getTarget();
        $params = $view->params();
        $paramsRoute = $params->fromRoute();
        $controller = $paramsRoute['__CONTROLLER'] ?? $paramsRoute['controller'] ?? null;
        $resourceName = $easyMeta->resourceName($controller);
        if (!in_array('browse/' . $resourceName, $placements)) {
            return;
        }

        $query = $params->fromQuery() ?: [];

        // Set site early.
        $site = $view->currentSite();
        $query['site_id'] = $site->id();

        // Manage exception for item-set/show early.
        $itemSetId = $paramsRoute['item-set-id'] ?? null;
        if ($itemSetId) {
            $query['item_set_id'] = $itemSetId;
        }

        // Get all resources of the result, not only the first page.
        // There is a specific limit for the number of resources to output.
        // For longer output, use job process for now.
        unset($query['page'], $query['limit']);

        echo $view->bulkExport($query);
    }

    public function handleViewBrowseAfterAdmin(Event $event): void
    {
        /** @var \Laminas\View\Renderer\PhpRenderer $view */
        $view = $event->getTarget();
        $params = $view->params();
        $query = $params->fromQuery() ?: [];

        // Get all resources of the result, not only the first page.
        // There is a specific limit for the number of resources to output.
        // For longer output, use job process for now.
        unset($query['page'], $query['limit']);

        echo $view->bulkExport($query);
    }

    public function handleViewBrowseAfterSelection(Event $event): void
    {
        $services = $this->getServiceLocator();
        if ($services->get('Omeka\Settings\Site')->get('selection_mode') !== 'flat') {
            return;
        }

        $view = $event->getTarget();
        $resourceType = 'resource';
        $user = $view->identity();
        if ($user) {
            $request = $view->params()->fromQuery();
            $request['owner_id'] = $user->getId();
            unset($request['page'], $request['limit']);
            // The view helper api doesn't manage options (returnScalar).
            $api = $services->get('Omeka\ApiManager');
            $query = $api->search('selection_resources', $request, ['returnScalar' => 'resource'])->getContent();
        }

        if (empty($query)) {
            $query = null;
        }

        echo $view->bulkExport($query, [
            'site' => $view->vars()->offsetGet('site'),
            'exporters' => $view->bulkExporters(),
            'resourceType' => $resourceType,
        ]);
    }

    public function handleEasyAdminCheckAndFixForm(Event $event): void
    {
        /** @var \EasyAdmin\Form\CheckAndFixForm $form */
        $form = $event->getTarget();

        $fieldset = $form->get('module_tasks');
        $valueOptions = $fieldset->get('process')->getValueOptions();
        $fieldset->get('process')->setValueOptions($valueOptions);
    }

    public function handleEasyAdminJob(Event $event): void
    {
        $process = $event->getParam('process');

    }
}
