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
use ILIAS\UI\URLBuilder;
use ILIAS\UI\URLBuilderToken;
use ILIAS\UI\Component\Table\Data as DataTable;
use ILIAS\UI\Component\Table\DataRetrieval;
use ILIAS\UI\Component\Table\DataRowBuilder;
use Psr\Http\Message\ServerRequestInterface;

class ilStudyProgrammeMailMemberSearchTableGUI implements DataRetrieval
{
    public const ALL_OBJECTS = 'ALL_OBJECTS';
    public const ACTION_SEND_MAIL = 'send_mail';

    protected const SORTABLE_FIELDS = ['login', 'name'];

    /**
     * @param array<int, array{user_id: int, login: string, name: string}> $records
     */
    public function __construct(
        protected ilStudyProgrammeMailMemberSearchGUI $parent_gui,
        protected int $root_obj_id,
        protected array $records,
        protected UIFactory $ui_factory,
        protected Data\Factory $data_factory,
        protected ilCtrl $ctrl,
        protected ilLanguage $lng,
        protected ServerRequestInterface $request,
        protected ?URLBuilder $url_builder,
        protected ?URLBuilderToken $row_id_token
    ) {
        $this->lng->loadLanguageModule('prg');
    }

    public function getTable(): DataTable
    {
        $cf = $this->ui_factory->table()->column();

        return $this->ui_factory->table()->data(
            $this,
            $this->lng->txt('members'),
            [
                'login' => $cf->text($this->lng->txt('login')),
                'name' => $cf->text($this->lng->txt('name')),
            ]
        )
            ->withId('mmsearch_' . $this->root_obj_id)
            ->withActions($this->getActions())
            ->withOrder($this->data_factory->order('name', Order::ASC))
            ->withRequest($this->request);
    }

    protected function getActions(): array
    {
        return [
            self::ACTION_SEND_MAIL => $this->ui_factory->table()->action()->multi(
                $this->lng->txt('mail_assignments'),
                $this->url_builder->withURI($this->data_factory->uri(
                    ILIAS_HTTP_PATH . '/' . $this->ctrl->getLinkTarget($this->parent_gui, 'sendMailToSelectedUsers')
                )),
                $this->row_id_token
            )
        ];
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
        $records = array_slice(
            $this->sortRecords($this->records, $order),
            $range->getStart(),
            $range->getLength()
        );

        foreach ($records as $record) {
            yield $row_builder->buildDataRow(
                (string) $record['user_id'],
                [
                    'login' => $record['login'],
                    'name' => $record['name'],
                ]
            );
        }
    }

    public function getTotalRowCount(
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): ?int {
        return count($this->records);
    }

    protected function sortRecords(array $records, Order $order): array
    {
        $field = (string) array_key_first($order->get());
        $direction = $order->get()[$field] ?? Order::ASC;
        if (!in_array($field, self::SORTABLE_FIELDS, true)) {
            return array_values($records);
        }

        usort(
            $records,
            static fn(array $a, array $b): int => strnatcasecmp((string) $a[$field], (string) $b[$field])
        );

        return $direction === Order::DESC
            ? array_reverse($records)
            : $records;
    }
}
