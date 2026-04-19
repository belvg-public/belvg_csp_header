<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

use Belvg\CspHeader\Repository\CspRuleRepository;
use Belvg\CspHeader\Service\ContextResolver;
use Belvg\CspHeader\Service\CspHeaderBuilder;
use Belvg\CspHeader\Service\CspPolicyEngine;
use PrestaShop\PrestaShop\Adapter\Configuration as LegacyConfiguration;
use PrestaShop\PrestaShop\Adapter\SymfonyContainer;

if (!defined('_PS_VERSION_')) {
    exit;
}

$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

class Belvg_csp_header extends Module
{
    public function __construct()
    {
        $this->name = 'belvg_csp_header';
        $this->version = '1.0.0';
        $this->author = 'BelVG';
        $this->tab = 'administration';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('BelVG CSP Manager', [], 'Modules.Belvgcspheader.Admin');
        $this->description = $this->trans('Easily monitor, build, and enforce Content Security Policy (CSP) headers to protect your store against XSS attacks', [], 'Modules.Belvgcspheader.Admin');
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => _PS_VERSION_];

        $this->tabs = [
            [
                'route_name' => 'belvg_csp_header_violations_index',
                'class_name' => 'AdminBelvgCspHeaderViolations',
                'visible' => true,
                'name' => 'CSP Violations',
                'parent_class_name' => 'AdminAdvancedParameters',
            ],
            [
                'route_name' => 'belvg_csp_header_rules_index',
                'class_name' => 'AdminBelvgCspHeaderRules',
                'visible' => true,
                'name' => 'CSP Whitelisted Rules',
                'parent_class_name' => 'AdminAdvancedParameters',
            ],
            [
                'route_name' => 'belvg_csp_header_candidates_index',
                'class_name' => 'AdminBelvgCspHeaderCandidates',
                'visible' => true,
                'name' => 'CSP Candidates',
                'parent_class_name' => 'AdminAdvancedParameters',
            ],
        ];
    }

    public function install(): bool
    {
        return parent::install()
            && $this->installDb()
            && $this->registerHook('actionFrontControllerInitAfter');
    }

    private function installDb(): bool
    {
        $sqlFile = __DIR__ . '/sql/install.sql';
        if (!file_exists($sqlFile)) {
            return false;
        }

        $sqlContent = file_get_contents($sqlFile);
        $sqlContent = str_replace(['_DB_PREFIX_', '_MYSQL_ENGINE_'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sqlContent);

        $queries = array_filter(array_map('trim', explode(';', $sqlContent)));

        foreach ($queries as $query) {
            if (!\Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    public function uninstall(): bool
    {
        Configuration::deleteByName('BELVG_CSP_MODE');
        Configuration::deleteByName('BELVG_CSP_NONCE_ENABLED');

        return parent::uninstall()
            && $this->uninstallDb();
    }

    /**
     * Drops the custom database table to prevent data bloating after module removal.
     *
     * @throws \PrestaShopException
     */
    private function uninstallDb(): bool
    {
        $sqlFile = __DIR__ . '/sql/uninstall.sql';
        if (!file_exists($sqlFile)) {
            return true;
        }

        $sqlContent = file_get_contents($sqlFile);
        $sqlContent = str_replace('_DB_PREFIX_', _DB_PREFIX_, $sqlContent);

        $queries = array_filter(array_map('trim', explode(';', $sqlContent)));

        foreach ($queries as $query) {
            if (!\Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Injects CSP on the Front Office (Legacy Environment).
     */
    public function hookActionFrontControllerInitAfter(array $params): void
    {
        $this->injectCspHeader();
    }

    private function injectCspHeader(): void
    {
        if (headers_sent()) {
            return;
        }

        try {
            $builder = null;

            $container = SymfonyContainer::getInstance();

            if ($container !== null && $container->has('belvg_csp_header.service.csp_header_builder')) {
                $builder = $container->get('belvg_csp_header.service.csp_header_builder');
            }

            if (!$builder) {
                $resolver = new ContextResolver();
                $repository = new CspRuleRepository();
                $configuration = new LegacyConfiguration();

                $engine = new CspPolicyEngine($resolver, $repository, $configuration);
                $builder = new CspHeaderBuilder($engine);
            }

            $csp = $builder->build();
            header(sprintf('%s: %s', $csp['name'], $csp['content']));

            $reportUri = Context::getContext()->link->getModuleLink('belvg_csp_header', 'report');
            header('Reporting-Endpoints: csp-endpoint="' . $reportUri . '"');
        } catch (\Exception $e) {
            PrestaShopLogger::addLog('CSP Injection Error: ' . $e->getMessage(), 3);
        }
    }

    /**
     * Configuration page logic
     */
    public function getContent(): string
    {
        $output = '';

        if (Tools::isSubmit('submitBelvgCsp')) {
            Configuration::updateValue('BELVG_CSP_MODE', (int) Tools::getValue('BELVG_CSP_MODE'));
            Configuration::updateValue('BELVG_CSP_NONCE_ENABLED', (int) Tools::getValue('BELVG_CSP_NONCE_ENABLED'));

            $resolver = new ContextResolver();
            $repository = new CspRuleRepository();
            $configuration = new LegacyConfiguration();

            $engine = new CspPolicyEngine($resolver, $repository, $configuration);
            $engine->clearCache();

            $output .= $this->displayConfirmation($this->trans('Settings updated.', [], 'Modules.Belvgcspheader.Admin'));
        }

        return $output . $this->renderForm();
    }

    protected function renderForm(): string
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->trans('CSP Settings', [], 'Modules.Belvgcspheader.Admin'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->trans('Enforce Mode', [], 'Modules.Belvgcspheader.Admin'),
                        'name' => 'BELVG_CSP_MODE',
                        'desc' => $this->trans('Disabled: Violations are only logged.<br>Enabled: Browser actively blocks unauthorized resources.', [], 'Modules.Belvgcspheader.Admin'),
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => 'Enabled'],
                            ['id' => 'active_off', 'value' => 0, 'label' => 'Disabled'],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->trans('!!! Experimental: Enable Nonce', [], 'Modules.Belvgcspheader.Admin'),
                        'name' => 'BELVG_CSP_NONCE_ENABLED',
                        'desc' => $this->trans('Adds a unique cryptographic nonce to script-src.<br>WARNING: This requires manual theme changes or inline scripts will break.', [], 'Modules.Belvgcspheader.Admin'),
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'nonce_on', 'value' => 1, 'label' => 'Enabled'],
                            ['id' => 'nonce_off', 'value' => 0, 'label' => 'Disabled'],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->trans('Save', [], 'Admin.Actions'),
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitBelvgCsp';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->fields_value['BELVG_CSP_MODE'] = Configuration::get('BELVG_CSP_MODE');
        $helper->fields_value['BELVG_CSP_NONCE_ENABLED'] = Configuration::get('BELVG_CSP_NONCE_ENABLED');

        return $helper->generateForm([$fields_form]);
    }
}
