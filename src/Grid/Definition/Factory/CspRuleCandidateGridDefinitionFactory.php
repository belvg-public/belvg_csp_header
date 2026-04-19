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

use PrestaShop\PrestaShop\Core\Grid\Action\Row\RowActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\SubmitRowAction;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollectionInterface;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractGridDefinitionFactory;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CspRuleCandidateGridDefinitionFactory extends AbstractGridDefinitionFactory
{
    protected function getId(): string
    {
        return 'csp_rule_candidate';
    }

    protected function getName(): string
    {
        return 'CSP Rule Candidates';
    }

    protected function getColumns(): ColumnCollectionInterface|ColumnCollection
    {
        return (new ColumnCollection())
            ->add(
                (new DataColumn('id'))
                    ->setName('ID')
                    ->setOptions(['field' => 'id']),
            )
            ->add(
                (new DataColumn('directive'))
                    ->setName('Directive')
                    ->setOptions(['field' => 'directive']),
            )
            ->add(
                (new DataColumn('value'))
                    ->setName('Value')
                    ->setOptions(['field' => 'value']),
            )
            ->add(
                (new DataColumn('occurrences'))
                    ->setName('Hits')
                    ->setOptions(['field' => 'occurrences']),
            )
            /*
             * @TODO: define risk scoring logic
            ->add(
                (new DataColumn('risk_score'))
                    ->setName('Risk')
                    ->setOptions(['field' => 'risk_score'])
            )
            */
            ->add(
                (new DataColumn('status'))
                    ->setName('Status')
                    ->setOptions(['field' => 'status']),
            )
            ->add(
                (new ActionColumn('actions'))
                    ->setName('Actions')
                    ->setOptions([
                        'actions' => (new RowActionCollection())
                            ->add(
                                (new SubmitRowAction('approve'))
                                    ->setName('Approve')
                                    ->setIcon('check')
                                    ->setOptions([
                                        'method' => 'POST',
                                        'route' => 'belvg_csp_header_candidates_approve',
                                        'route_param_name' => 'candidateId',
                                        'route_param_field' => 'id',
                                        'confirm_message' => 'Approve this CSP rule?',
                                    ]),
                            )
                            ->add(
                                (new SubmitRowAction('reject'))
                                    ->setName('Reject')
                                    ->setIcon('delete')
                                    ->setOptions([
                                        'method' => 'POST',
                                        'route' => 'belvg_csp_header_candidates_reject',
                                        'route_param_name' => 'candidateId',
                                        'route_param_field' => 'id',
                                        'confirm_message' => 'Reject this CSP rule?',
                                    ]),
                            ),
                    ]),
            );
    }
}
