<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);

use ILIAS\Data;
use ILIAS\Data\Order;
use ILIAS\Data\Range;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\UI\Renderer as UIRenderer;
use ILIAS\UI\URLBuilder;
use ILIAS\UI\URLBuilderToken;
use ILIAS\UI\Component\Table\Data as DataTable;
use ILIAS\UI\Component\Table\DataRetrieval;
use ILIAS\UI\Component\Table\DataRow;
use ILIAS\UI\Component\Table\DataRowBuilder;
use ILIAS\UI\Component\Table\Action\Action;
use ILIAS\UI\Component\Table\Column\Column;
use ILIAS\UI\Component\Input\Container\Filter\Standard as Filter;
use ILIAS\UI\Component\Link\Standard as Link;
use ILIAS\StudyProgramme\Members\TableAction;
use Psr\Http\Message\ServerRequestInterface;

class ilStudyProgrammeMembersTableGUI implements DataRetrieval
{
    public const ALL_OBJECTS = 'ALL_OBJECTS';

    protected ilObjStudyProgramme $prg;
    protected bool $prg_has_lp_children;
    protected ?Filter $filter = null;
    protected array $filter_values = [];

    public function __construct(
        protected int $prg_obj_id,
        protected int $prg_ref_id,
        protected ilObjStudyProgrammeMembersGUI $parent_gui,
        protected ilPRGPermissionsHelper $permissions,
        protected Data\Factory $data_factory,
        protected UIFactory $ui_factory,
        protected UIRenderer $ui_renderer,
        protected ilStudyProgrammeUserTable $prg_user_table,
        protected ilPRGAssignmentFilter $custom_filter,
        protected ilObjUser $user,
        protected ilCtrl $ctrl,
        protected ilLanguage $lng,
        protected ilUIService $ui_service,
        protected ServerRequestInterface $request,
        protected ?URLBuilder $url_builder,
        protected ?URLBuilderToken $row_id_token
    ) {
        $this->prg = ilObjStudyProgramme::getInstanceByRefId($prg_ref_id);
        $this->prg_has_lp_children = $this->prg->hasLPChildren();
    }

    /**
     * @return array{0: Filter, 1: DataTable}
     */
    public function getFilterAndTable(): array
    {
        return [
            $this->getFilter(),
            $this->getTable()
        ];
    }

    /**
     * @return string[]
     */
    public function getAllProgressIds(): array
    {
        $this->getFilter();
        $rows = $this->prg_user_table->fetchData(
            $this->prg_obj_id,
            $this->getValidUserIds(),
            $this->data_factory->order('prgrs_id', Order::ASC),
            $this->custom_filter->withValues($this->filter_values)
        );
        return array_map(
            static fn(ilStudyProgrammeUserTableRow $row): string => (string) $row->getId(),
            $rows
        );
    }

    protected function getFilter(): Filter
    {
        if ($this->filter !== null) {
            return $this->filter;
        }

        $inputs = $this->custom_filter->getInputs($this->ui_factory->input()->field());
        $this->filter = $this->ui_service->filter()->standard(
            'sp_member_list_filter_' . $this->prg_obj_id,
            $this->ctrl->getLinkTarget($this->parent_gui, 'view'),
            $inputs,
            array_fill(0, count($inputs), true),
            true,
            true
        );
        $this->filter_values = $this->ui_service->filter()->getData($this->filter) ?? [];
        return $this->filter;
    }

    protected function getTable(): DataTable
    {
        $this->getFilter();

        return $this->ui_factory->table()->data(
            $this,
            $this->lng->txt('members'),
            $this->getColumns()
        )
            ->withId('sp_member_list_' . $this->prg_obj_id)
            ->withActions($this->getActions())
            ->withOrder($this->data_factory->order('name', Order::ASC))
            ->withFilter($this->filter_values)
            ->withRequest($this->request);
    }

    /**
     * @return array<string, Column>
     */
    protected function getColumns(): array
    {
        $cf = $this->ui_factory->table()->column();
        $columns = [];

        foreach ($this->prg_user_table->getColumns($this->prg_obj_id, false, $this->prg->isCertificateActive()) as $column) {
            [$col, $lng_var, $optional, $lp, $no_lp] = $column;

            $show_by_lp = ($this->prg_has_lp_children && $lp) || (!$this->prg_has_lp_children && $no_lp);
            if (!$show_by_lp) {
                continue;
            }

            $columns[$col] = $col === 'cert_relevance'
                ? $cf->link($lng_var)
                : $cf->text($lng_var);

            if ($optional) {
                $columns[$col] = $columns[$col]->withIsOptional(true, false);
            }
        }

        return $columns;
    }

    /**
     * @return array<string, Action>
     */
    protected function getActions(): array
    {

        $af = $this->ui_factory->table()->action();
        $actions = [];
        foreach ($this->getAvailableActions() as $member_action) {
            $action = $af->{$member_action->getTableActionType()}(
                $this->lng->txt($member_action->getActionLabel()),
                $this->url_builder->withURI($this->getActionURI($member_action->getCommand(), $member_action->isAsync())),
                $this->row_id_token
            );
            $actions[$member_action->value] = $member_action->isAsync() ? $action->withAsync() : $action;
        }
        return $actions;
    }

    /**
     * @return TableAction[]
     */
    protected function getAvailableActions(): array
    {
        $certificate_active = $this->prg->isCertificateActive();
        return array_values(array_filter(
            TableAction::cases(),
            fn(TableAction $action): bool => $action->isAvailable($this->permissions, $certificate_active)
        ));
    }

    protected function getActionURI(string $cmd, bool $async = false): Data\URI
    {
        return $this->data_factory->uri(
            ILIAS_HTTP_PATH . '/' . $this->ctrl->getLinkTarget($this->parent_gui, $cmd, '', $async)
        );
    }

    public function getRows(
        DataRowBuilder $row_builder,
        array $visible_column_ids,
        Range $range,
        Order $order,
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): Generator {
        $members_list = $this->prg_user_table->fetchData(
            $this->prg_obj_id,
            $this->getValidUserIds(),
            $order,
            $this->custom_filter->withValues($filter_data ?? []),
            $range->getLength(),
            $range->getStart()
        );

        foreach ($members_list as $row) {
            yield $this->buildDataRow($row_builder, $row, $visible_column_ids);
        }
    }

    public function getTotalRowCount(
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): ?int {
        return $this->prg_user_table->countFetchData(
            $this->prg_obj_id,
            $this->getValidUserIds(),
            $this->custom_filter->withValues($filter_data ?? [])
        );
    }

    /**
     * @param string[] $visible_column_ids
     */
    protected function buildDataRow(
        DataRowBuilder $row_builder,
        ilStudyProgrammeUserTableRow $row,
        array $visible_column_ids
    ): DataRow {
        $record = [];
        foreach ($visible_column_ids as $column_id) {
            $value = $this->getCellValue($row, $column_id);
            if ($value !== null) {
                $record[$column_id] = $value;
            }
        }

        $data_row = $row_builder->buildDataRow((string) $row->getId(), $record);

        foreach (TableAction::cases() as $action) {
            if (!$action->allowActionForRecord($row)) {
                $data_row = $data_row->withDisabledAction($action->value);
            }
        }

        return $data_row;
    }

    protected function getCellValue(ilStudyProgrammeUserTableRow $row, string $column_id): string|Link|null
    {
        return match ($column_id) {
            'name' => $this->getNameCell($row),
            'login' => $row->getLogin(),
            'prg_status' => $row->getStatus(),
            'prg_completion_date' => $row->getCompletionDate(),
            'prg_completion_by' => $this->getCompletionByCell($row),
            'points' => $row->getPointsReachable(),
            'points_required' => $row->getPointsRequired(),
            'points_current' => $row->getPointsCurrent(),
            'prg_custom_plan' => $row->getCustomPlan(),
            'prg_belongs_to' => $row->getBelongsTo(),
            'prg_assign_date' => $row->getAssignmentDate(),
            'prg_assigned_by' => $row->getAssignmentBy(),
            'prg_deadline' => $row->getDeadline(),
            'prg_expiry_date' => $row->getExpiryDate(),
            'prg_validity' => $row->getValidity(),
            'org_units' => $row->getOrgUs(),
            'gender' => $row->getGender(),
            'cert_relevance' => $row->getCertificateRelevance()
                ? $this->getCertificateLink($row->getUsrId())
                : null,
            default => $this->getUserDataCell($row, $column_id),
        };
    }

    protected function getNameCell(ilStudyProgrammeUserTableRow $row): string
    {
        $name = $row->getLastname() . ', ' . $row->getFirstname();
        if (!$row->isUserActiveRaw()) {
            $name .= ' (' . $this->lng->txt('usr_account_inactive') . ')';
        }
        return $name;
    }

    protected function getUserDataCell(ilStudyProgrammeUserTableRow $row, string $column_id): string
    {
        $value = $row->getUserInformation()->getUserData($column_id);
        return is_scalar($value) ? (string) $value : '';
    }

    protected function getCompletionByCell(ilStudyProgrammeUserTableRow $row): string
    {
        $completion_by = $row->getCompletionBy();
        $completion_by_obj_ids = $row->getCompletionByObjIds();
        if (!$completion_by_obj_ids) {
            return $completion_by;
        }

        $out = [];
        foreach ($completion_by_obj_ids as $completion_by_obj_id) {
            $type = ilObject::_lookupType($completion_by_obj_id);
            if ($type === 'crs') {
                $out[] = $this->getCompletionLink($completion_by_obj_id, $completion_by);
            } else {
                $out[] = $this->getCompletionLink(
                    $completion_by_obj_id,
                    ilStudyProgrammeUserTable::lookupTitle($completion_by_obj_id)
                );
            }
        }
        return implode(', ', $out);
    }

    protected function getValidUserIds(): ?array
    {
        if ($this->permissions->may($this->permissions::ROLEPERM_MANAGE_MEMBERS)) {
            return null;
        }

        $valid_user_ids = $this->permissions->getUserIdsSusceptibleTo(ilOrgUnitOperation::OP_VIEW_MEMBERS);
        array_unshift($valid_user_ids, $this->user->getId());
        return $valid_user_ids;
    }

    protected function getCompletionLink(int $target_obj_id, string $title): string
    {
        $link = $title;
        $ref_ids = ilObject::_getAllReferences($target_obj_id);
        foreach ($ref_ids as $ref_id) {
            if (!ilObject::_isInTrash($ref_id)) {
                $url = ilLink::_getStaticLink($ref_id, "crs");
                $link = $this->ui_renderer->render($this->ui_factory->link()->standard($title, $url));
            }
        }
        return $link;
    }

    protected function getCertificateLink(int $usr_id): Link
    {
        $this->ctrl->setParameter($this->parent_gui, 'cert_usr_id', $usr_id);
        $cert_url = $this->ctrl->getLinkTarget($this->parent_gui, 'deliverCertificate');
        $this->ctrl->setParameter($this->parent_gui, 'cert_usr_id', null);
        $icon = $this->ui_renderer->render(
            $this->ui_factory->symbol()->icon()->standard('cert', 'relevant', 'small')
        );
        return $this->ui_factory->link()->standard($icon, $cert_url);
    }
}
