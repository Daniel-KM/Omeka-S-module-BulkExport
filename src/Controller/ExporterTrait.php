<?php declare(strict_types=1);

namespace BulkExport\Controller;

use Common\Mvc\Controller\Plugin\JSend;
use Common\Stdlib\PsrMessage;
use Laminas\Session\Container;
use Laminas\View\Model\JsonModel;
use Laminas\View\Model\ViewModel;

trait ExporterTrait
{
    protected function output($resources = null, ?string $resourceName = null)
    {
        if (!$resourceName) {
            $resourceName = $this->resourceNameFromRoute();
            if (!$resourceName) {
                throw new \Omeka\Mvc\Exception\NotFoundException(
                    $this->translate('Unsupported resource type to export.') // @translate
                );
            }
        }

        /** @var \BulkExport\Mvc\Controller\Plugin\ExportFormatter $exportFormatter */
        $exportFormatter = $this->exportFormatter();

        $format = $this->params()->fromRoute('format');
        if (!$exportFormatter->has($format)) {
            throw new \Omeka\Mvc\Exception\NotFoundException((string) new PsrMessage(
                $this->translate('Unsupported format "{format}".'), // @translate
                ['format' => $format]
            ));
        }

        // Below are set the same settings in admin/api or site.
        $isSiteRequest = $this->status()->isSiteRequest();
        $settings = $isSiteRequest ? $this->siteSettings() : $this->settings();

        $isZip = $format === 'zip';
        if ($isZip && !$this->identity() && $settings->get('bulkexport_zip_require_login', true)) {
            throw new \Omeka\Mvc\Exception\PermissionDeniedException(
                $this->translate('Log in to download files.') // @translate
            );
        }

        if (!$resources) {
            $resources = $this->resourcesFromRoute($resourceName);
        }

        $resourceLimit = $this->bulkExportLimit();

        // Copied in \ApiInfo\Controller\ApiController::getExportOptions().
        /** @see \BulkExport\Controller\Admin\ExporterController::startAction() */
        $options = [];
        $options['site_slug'] = $isSiteRequest ? $this->params('site-slug') : null;
        $options['metadata'] = $settings->get('bulkexport_metadata', []);
        $options['metadata_size'] = $settings->get('bulkexport_metadata_size', '');
        $options['metadata_exclude'] = $settings->get('bulkexport_metadata_exclude', []);
        $options['metadata_exclude_size'] = $settings->get('bulkexport_metadata_exclude_size', '');
        $options['format_fields'] = $settings->get('bulkexport_format_fields', 'name');
        $options['format_fields_labels'] = $settings->get('bulkexport_format_fields_labels', []);
        $options['format_generic'] = $settings->get('bulkexport_format_generic', 'string');
        $options['format_resource'] = $settings->get('bulkexport_format_resource', 'url_title');
        $options['format_resource_property'] = $settings->get('bulkexport_format_resource_property', 'dcterms:identifier');
        $options['format_uri'] = $settings->get('bulkexport_format_uri', 'uri_label');
        $options['language'] = $settings->get('bulkexport_language', '');
        $options['template'] = $settings->get('bulkexport_template');
        $options['separator'] = $settings->get('bulkexport_separator', ' | ');
        $options['value_per_column'] = (bool) $settings->get('bulkexport_value_per_column', false);
        $options['column_metadata'] = $settings->get('bulkexport_column_metadata', []);
        $options['is_site_request'] = $isSiteRequest;
        $options['resource_type'] = $resourceName;
        $options['limit'] = $resourceLimit;
        if ($isZip) {
            $options['zip_files'] = $settings->get('bulkexport_zip_files', 'original');
            $options['zip_media_types'] = $settings->get('bulkexport_zip_media_types', []);
            $options['zip_limit'] = (int) $settings->get('bulkexport_zip_limit', 100);
            $options['zip_max_size'] = (int) $settings->get('bulkexport_zip_max_size', 500);
            $options['zip_files_naming'] = $settings->get('bulkexport_zip_files_naming', 'item_folder');
        }

        // The zip is checked via ajax before the download.
        $isCheck = $isZip && $this->getRequest()->isXmlHttpRequest();

        // The download may require the token of the check.
        $requireToken = $isZip && $isSiteRequest && $settings->get('bulkexport_zip_require_dialog', false);
        if ($requireToken && !$isCheck && !$this->isValidZipToken((string) $this->params()->fromQuery('bulkexport_token'))) {
            return $this->outputError($this->translate(
                'Enable javascript to download the files.' // @translate
            ));
        }

        try {
            $formatter = $exportFormatter
                ->get($format)
                ->format($resources, null, $options);
            return $isCheck
                ? $this->zipSummary($formatter, $requireToken)
                : $formatter->getResponse();
        } catch (\BulkExport\Exception\OutputException $e) {
            if ($isCheck) {
                return $this->jSend(JSend::FAIL, null, $e->getMessage());
            }
            // Public themes don't display the flash messages.
            if ($isSiteRequest) {
                return $this->outputError($e->getMessage());
            }
            $this->messenger()->addError($e->getMessage());
            return $this->redirect()->toUrl($this->refererOrHomeUrl());
        }
    }

    protected function zipSummary(\BulkExport\Formatter\Zip $formatter, bool $withToken = false): JsonModel
    {
        $summary = $formatter->getSummary();
        if (!$summary) {
            return $this->jSend(JSend::ERROR, null, $this->translate(
                'Unable to prepare the zip.' // @translate
            ));
        }
        if ($withToken) {
            $url = $this->getRequest()->getUriString();
            $summary['url'] = $url . (strpos($url, '?') === false ? '?' : '&')
                . 'bulkexport_token=' . $this->createZipToken();
        }
        $message = new PsrMessage(
            '{count} files ({size}) will be downloaded.', // @translate
            ['count' => $summary['count'], 'size' => $this->formatSize($summary['size'])]
        );
        return $this->jSend(JSend::SUCCESS, $summary, $message);
    }

    /**
     * Create a token valid one hour in the session.
     */
    protected function createZipToken(): string
    {
        $token = bin2hex(random_bytes(16));
        $container = new Container('BulkExport');
        $tokens = array_filter($container->zipTokens ?? [], fn ($expire) => $expire > time());
        $tokens[$token] = time() + 3600;
        $container->zipTokens = $tokens;
        return $token;
    }

    protected function isValidZipToken(string $token): bool
    {
        $tokens = (new Container('BulkExport'))->zipTokens ?? [];
        return strlen($token) === 32
            && isset($tokens[$token])
            && $tokens[$token] > time();
    }

    protected function formatSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;
        return round($bytes / (1024 ** $power), 1) . ' ' . $units[$power];
    }

    protected function outputError(string $message): ViewModel
    {
        $this->getResponse()->setStatusCode(400);
        return (new ViewModel([
            'message' => $message,
            'backUrl' => $this->refererOrHomeUrl(),
        ]))->setTemplate('common/bulk-export-output-error');
    }

    protected function refererOrHomeUrl(): string
    {
        $request = $this->getRequest();
        $referer = (string) $request->getServer('HTTP_REFERER');
        if ($referer && parse_url($referer, PHP_URL_HOST) === $request->getUri()->getHost()) {
            return $referer;
        }
        return $this->status()->isSiteRequest()
            ? $this->url()->fromRoute('site', [], true)
            : $this->url()->fromRoute('admin');
    }

    protected function resourceNameFromRoute(): ?string
    {
        $params = $this->params();

        // Support common modules.
        $resourceType = $params->fromRoute('__CONTROLLER__');
        if (isset(\BulkExport\Formatter\AbstractFormatter::RESOURCES[$resourceType])) {
            return \BulkExport\Formatter\AbstractFormatter::RESOURCES[$resourceType];
        } elseif (in_array($resourceType, [
            'AdvancedSearch\Controller\IndexController',
            'AdvancedSearch\Controller\SearchController',
            'Search\Controller\IndexController',
        ])) {
            // TODO It may be an item set.
            return 'resources';
        } elseif ($resourceType === 'Omeka\Controller\ApiLocal'
            || $resourceType === 'Omeka\Controller\Api'
        ) {
            $resourceName = $params->fromRoute('resource');
            return in_array($resourceName, \BulkExport\Formatter\AbstractFormatter::RESOURCES)
                ? $resourceName
                : null;
        } else {
            // Support module CleanUrl, that kept original route in forward.
            $resourceTypeClean = $params->fromRoute('forward');
            return $resourceTypeClean
                && isset(\BulkExport\Formatter\AbstractFormatter::RESOURCES[$resourceTypeClean['__CONTROLLER__']])
                ? \BulkExport\Formatter\AbstractFormatter::RESOURCES[$resourceTypeClean['__CONTROLLER__']]
                : null;
        }
        return null;
    }

    protected function bulkExportLimit(): int
    {
        $settings = $this->settings();
        $isSiteRequest = $this->status()->isSiteRequest();
        $resourceLimit = $settings->get('bulkexport_limit');
        if ($isSiteRequest) {
            $siteSettings = $this->siteSettings();
            $resourceLimit = $siteSettings->get('bulkexport_limit') ?: $settings->get('bulkexport_limit');
        } else {
        }
        $resourceLimit = (int) $resourceLimit ?: \Omeka\Stdlib\Paginator::PER_PAGE;
        return $resourceLimit;
    }

    protected function resourcesFromRoute(string $resourceName)
    {
        $params = $this->params();

        $isSiteRequest = $this->status()->isSiteRequest();

        $settings = $this->settings();
        if ($isSiteRequest) {
            $siteSettings = $this->siteSettings();
        }

        // This is the direct output, so always limited by the configured limit.
        // TODO Limit with pagination (but here without pagination).
        $resourceLimit = $this->bulkExportLimit();

        // Check the id in the route first to manage the direct route.
        $id = $params->fromRoute('id');
        if ($id) {
            $resources = (int) $id;
            // Return a 404 for a missing or private resource, not an error 500
            // from the formatter (urls are crawled by bots).
            $this->api()->read($resourceName, $resources);
        } else {
            $id = $params->fromQuery('id');
            if ($id) {
                if (is_array($id)) {
                    $resources = $id;
                    $id = null;
                } elseif (strpos($id, ',')) {
                    $resources = explode(',', $id);
                    $id = null;
                } else {
                    $id = (int) $id;
                    $resources = $id;
                }
                if (is_array($resources)) {
                    $resources = array_values(array_unique(array_filter(array_map('intval', $resources))));
                    if (!$resources) {
                        throw new \Omeka\Mvc\Exception\RuntimeException(
                            $this->translate('The list of ids should be a list of numeric internal identifiers.') // @translate
                        );
                    }
                    // This is the direct output, so it is always limited by the
                    // configured limit.
                    $resources = array_slice($resources, 0, $resourceLimit);
                }
            } elseif ($resourceName === 'resources' && version_compare(\Omeka\Module::VERSION, '4.1', '<')) {
                throw new \Omeka\Mvc\Exception\RuntimeException(
                    $this->translate('A query cannot be used to export "resources" before Omeka S v4.1: set the resource type or use the list of ids instead.') // @translate
                );
            } else {
                $resources = $params->fromQuery();
                unset($resources['bulkexport_token']);
                // Avoid issue when the query contains a page without per_page,
                // for example when copying the url query.
                if (empty($resources['page'])) {
                    unset($resources['page']);
                    unset($resources['per_page']);
                    // This is the direct output, so it is always limited by the
                    // configured limit, so get the ids directly here.
                    $resources['limit'] = $resourceLimit;
                } else {
                    // TODO Is to limit pagination per page really useful in direct output? The api controller does not bypass it.
                    // Don't use the value set inside the query for security.
                    if ($isSiteRequest) {
                        $paginationPerPage = $siteSettings->get('pagination_per_page') ?: $settings->get('pagination_per_page');
                    } else {
                        $paginationPerPage = $settings->get('pagination_per_page');
                    }
                    $resources['per_page'] = $paginationPerPage ?: \Omeka\Stdlib\Paginator::PER_PAGE;
                }
                $resources = $this->api()->search($resourceName, $resources, ['returnScalar' => 'id'])->getContent();
            }
        }

        return $resources;
    }
}
