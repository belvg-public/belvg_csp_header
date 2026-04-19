<?php
/**
 * BelVG CSP Manager
 *
 * @author    Pavel Novitsky <pavel@belvg.com>
 * @copyright Since 2026 BelVG
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

declare(strict_types=1);

namespace Belvg\CspHeader\Grid\Definition\Factory;

use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollectionInterface;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\RowActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\SubmitRowAction;
use PrestaShop\PrestaShop\Core\Grid\Action\Type\LinkGridAction;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollectionInterface;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractGridDefinitionFactory;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspRuleGridDefinitionFactory extends AbstractGridDefinitionFactory
{
    protected function getId(): string
    {
        return 'csp_rule';
    }

    protected function getName(): string
    {
        return 'Whitelisted Rules';
    }

    protected function getColumns(): ColumnCollectionInterface|ColumnCollection
    {
        return (new ColumnCollection())
            ->add((new DataColumn('id'))->setName('ID')->setOptions(['field' => 'id']))
            ->add((new DataColumn('directive'))->setName('Directive')->setOptions(['field' => 'directive']))
            ->add((new DataColumn('allowed_domain'))->setName('Allowed Domain/Resource')->setOptions(['field' => 'allowed_domain']))
            ->add(
                (new ActionColumn('actions'))
                    ->setName('Actions')
                    ->setOptions([
                        'actions' => (new RowActionCollection())
                            ->add(
                                (new SubmitRowAction('delete'))
                                    ->setName('Revoke Rule')
                                    ->setIcon('delete')
                                    ->setOptions([
                                        'method' => 'POST',
                                        'route' => 'belvg_csp_header_rules_delete',
                                        'route_param_name' => 'ruleId',
                                        'route_param_field' => 'id',
                                        'confirm_message' => 'Remove this from the whitelist?',
                                    ])
                            ),
                    ])
            );
    }

    protected function getGridActions(): GridActionCollection|GridActionCollectionInterface
    {
        return (new GridActionCollection())
            ->add(
                (new LinkGridAction('export_rules'))
                    ->setName('Export CSV')
                    ->setIcon('cloud_download')
                    ->setOptions([
                        'route' => 'belvg_csp_header_rules_export',
                    ])
            );
    }
}
