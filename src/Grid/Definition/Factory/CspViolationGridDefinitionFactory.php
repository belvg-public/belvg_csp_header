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
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DateTimeColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractGridDefinitionFactory;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspViolationGridDefinitionFactory extends AbstractGridDefinitionFactory
{
    protected function getId(): string
    {
        return 'csp_violation';
    }

    protected function getName(): string
    {
        return 'CSP Violations';
    }

    protected function getColumns(): ColumnCollectionInterface|ColumnCollection
    {
        return (new ColumnCollection())
            ->add(
                (new DataColumn('id'))
                    ->setName('ID')
                    ->setOptions(['field' => 'id'])
            )
            ->add(
                (new DataColumn('directive'))
                    ->setName('Directive')
                    ->setOptions(['field' => 'directive'])
            )
            ->add(
                (new DataColumn('blocked_uri'))
                    ->setName('Blocked URI')
                    ->setOptions(['field' => 'blocked_uri'])
            )
            ->add(
                (new DataColumn('document_uri'))
                    ->setName('Found On Page')
                    ->setOptions(['field' => 'document_uri'])
            )
            ->add(
                (new DataColumn('occurrences'))
                    ->setName('Hits')
                    ->setOptions(['field' => 'occurrences'])
            )
            ->add(
                (new DateTimeColumn('updated_at'))
                    ->setName('Last Seen')
                    ->setOptions([
                        'field' => 'updated_at',
                        'format' => 'Y-m-d H:i:s',
                    ])
            )
            ->add(
                (new ActionColumn('actions'))
                    ->setName('Actions')
                    ->setOptions([
                        'actions' => (new RowActionCollection())
                            ->add(
                                (new SubmitRowAction('approve'))
                                    ->setName('Approve')
                                    ->setIcon('check_circle')
                                    ->setOptions([
                                        'method' => 'POST',
                                        'route' => 'belvg_csp_header_violations_approve',
                                        'route_param_name' => 'violationId',
                                        'route_param_field' => 'id',
                                        'confirm_message' => 'Add this URI to the allowed policy?',
                                    ])
                            )
                            ->add(
                                (new SubmitRowAction('delete'))
                                    ->setName('Delete')
                                    ->setIcon('delete')
                                    ->setOptions([
                                        'method' => 'POST',
                                        'route' => 'belvg_csp_header_violations_delete',
                                        'route_param_name' => 'violationId',
                                        'route_param_field' => 'id',
                                        'confirm_message' => 'Are you sure you want to delete this log?',
                                    ])
                            ),
                    ])
            );
    }

    protected function getGridActions(): GridActionCollection|GridActionCollectionInterface
    {
        return (new GridActionCollection())
            ->add(
                (new LinkGridAction('export_violations'))
                    ->setName('Export CSV')
                    ->setIcon('cloud_download')
                    ->setOptions([
                        'route' => 'belvg_csp_header_violations_export',
                    ])
            )
            ->add(
                (new LinkGridAction('clear_all'))
                    ->setName('Clear All Logs')
                    ->setIcon('delete')
                    ->setOptions([
                        'route' => 'belvg_csp_header_violations_clear',
                    ])
            );
    }
}
