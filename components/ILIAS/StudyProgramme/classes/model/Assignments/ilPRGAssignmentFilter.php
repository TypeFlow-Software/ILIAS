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

use ILIAS\UI\Component\Input\Field\Factory as FieldFactory;
use ILIAS\UI\Component\Input\Container\Filter\FilterInput;

class ilPRGAssignmentFilter
{
    public const FIELD_HIDE_IRRELEVANT = 'prg_status_hide_irrelevant';
    public const FIELD_USR_ACTIVE = 'usr_active';
    public const FIELD_NAME = 'name';
    public const OPTION_YES = '1';
    public const OPTION_NO = '0';

    protected ilLanguage $lng;
    protected array $values = [];

    public function __construct(
        ilLanguage $lng,
        protected ilDBInterface $db
    ) {
        $this->lng = $lng;
    }

    public function withValues(array $values): self
    {
        $clone = clone $this;
        $clone->values = $values;
        return $clone;
    }

    public function toConditions(): array
    {
        $conditions = [];
        foreach ($this->getCleanedValues() as $field => $value) {
            switch ($field) {
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS:
                    $conditions[] = ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS . '=' . (int) $value;
                    break;
                case self::FIELD_HIDE_IRRELEVANT:
                    $conditions[] = ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS . '<>' . ilPRGProgress::STATUS_NOT_RELEVANT;
                    break;
                case self::FIELD_NAME:
                    $conditions[] = '('
                        . $this->db->like('memberdata.firstname', 'text', '%' . $value . '%') . ' OR' . PHP_EOL
                        . $this->db->like('memberdata.lastname', 'text', '%' . $value . '%') . ' OR' . PHP_EOL
                        . $this->db->like('memberdata.login', 'text', '%' . $value . '%') . PHP_EOL
                        . ')';
                    break;
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_INVALIDATED:
                    if ((int) $value === ilStudyProgrammeUserTable::VALIDITY_OPTION_INVALID) {
                        $conditions[] = ilPRGAssignmentDBRepository::PROGRESS_FIELD_INVALIDATED . ' = 1';
                    }
                    if ((int) $value === ilStudyProgrammeUserTable::VALIDITY_OPTION_VALID) {
                        $conditions[] = ilPRGAssignmentDBRepository::PROGRESS_FIELD_INVALIDATED . ' = 0';
                        $conditions[] = '('
                            . ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS . '=' . ilPRGProgress::STATUS_COMPLETED
                            . ' OR '
                            . ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS . '=' . ilPRGProgress::STATUS_ACCREDITED
                        . ')';
                    }
                    break;
                case self::FIELD_USR_ACTIVE:
                    if ((int) $value === ilStudyProgrammeUserTable::OPTION_USR_ACTIVE) {
                        $conditions[] = 'memberdata.active = 1';
                    }
                    if ((int) $value === ilStudyProgrammeUserTable::OPTION_USR_INACTIVE) {
                        $conditions[] = 'memberdata.active = 0';
                    }
                    break;
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_VQ_DATE:
                    [$from, $to] = $value;
                    if ($from) {
                        $conditions[] = 'vq_date >= \'' . $from . ' 00:00:00\'';
                    }
                    if ($to) {
                        $conditions[] = 'vq_date <= \'' . $to . ' 23:59:59\'';
                    }
                    break;
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_DEADLINE:
                    [$from, $to] = $value;
                    $conditions[] = 'deadline IS NOT NULL';
                    $conditions[] = ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS
                        . ' NOT IN (' .
                            ilPRGProgress::STATUS_COMPLETED . ',' .
                            ilPRGProgress::STATUS_ACCREDITED
                        . ')';
                    if ($from) {
                        $conditions[] = 'deadline >= \'' . $from . '\'';
                    }
                    if ($to) {
                        $conditions[] = 'deadline <= \'' . $to . '\'';
                    }
                    break;
                default:
                    throw new ilException("missing field in filter (to condition): " . $field, 1);
            }
        }
        return $conditions;
    }

    protected function getCleanedValues(): array
    {
        $ret = [];
        foreach ($this->values as $id => $value) {
            switch ($id) {
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS:
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_INVALIDATED:
                case self::FIELD_USR_ACTIVE:
                    if (is_numeric($value)) {
                        $ret[$id] = (int) $value;
                    }
                    break;
                case self::FIELD_HIDE_IRRELEVANT:
                    if ($value === true || (string) $value === self::OPTION_YES) {
                        $ret[$id] = true;
                    }
                    break;
                case self::FIELD_NAME:
                    if (is_string($value) && trim($value) !== '') {
                        $ret[$id] = trim($value);
                    }
                    break;
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_VQ_DATE:
                case ilPRGAssignmentDBRepository::PROGRESS_FIELD_DEADLINE:
                    $range = $this->toDateRange($value);
                    if ($range !== null) {
                        $ret[$id] = $range;
                    }
                    break;
            }
        }
        return $ret;
    }

    /**
     * @return array{0: ?string, 1: ?string}|null
     */
    protected function toDateRange(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $dates = array_map(
            fn($date) => $this->toSqlDate($date),
            array_slice(array_values($value), 0, 2)
        );
        $dates = array_pad($dates, 2, null);
        if ($dates[0] === null && $dates[1] === null) {
            return null;
        }
        return $dates;
    }

    protected function toSqlDate(mixed $date): ?string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('Y-m-d');
        }
        if (!is_string($date) || trim($date) === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($date))->format('Y-m-d');
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @return array<string, FilterInput>
     */
    public function getInputs(FieldFactory $field_factory): array
    {
        return [
            ilPRGAssignmentDBRepository::PROGRESS_FIELD_INVALIDATED => $field_factory->select(
                $this->lng->txt('prg_validity'),
                [
                    ilStudyProgrammeUserTable::VALIDITY_OPTION_VALID => $this->lng->txt("prg_still_valid"),
                    ilStudyProgrammeUserTable::VALIDITY_OPTION_INVALID => $this->lng->txt("prg_not_valid")
                ]
            ),
            ilPRGAssignmentDBRepository::PROGRESS_FIELD_STATUS => $field_factory->select(
                $this->lng->txt('status'),
                [
                    ilPRGProgress::STATUS_IN_PROGRESS => $this->lng->txt("prg_status_in_progress"),
                    ilPRGProgress::STATUS_COMPLETED => $this->lng->txt("prg_status_completed"),
                    ilPRGProgress::STATUS_ACCREDITED => $this->lng->txt("prg_status_accredited"),
                    ilPRGProgress::STATUS_NOT_RELEVANT => $this->lng->txt("prg_status_not_relevant"),
                    ilPRGProgress::STATUS_FAILED => $this->lng->txt("prg_status_failed")
                ]
            ),
            self::FIELD_HIDE_IRRELEVANT => $field_factory->select(
                $this->lng->txt(self::FIELD_HIDE_IRRELEVANT),
                [
                    self::OPTION_YES => $this->lng->txt('yes'),
                    self::OPTION_NO => $this->lng->txt('no')
                ]
            ),
            self::FIELD_USR_ACTIVE => $field_factory->select(
                $this->lng->txt(self::FIELD_USR_ACTIVE),
                [
                    ilStudyProgrammeUserTable::OPTION_USR_ACTIVE => $this->lng->txt("active_only"),
                    ilStudyProgrammeUserTable::OPTION_USR_INACTIVE => $this->lng->txt("inactive_only")
                ]
            ),
            self::FIELD_NAME => $field_factory->text(
                $this->lng->txt(self::FIELD_NAME)
            ),
            ilPRGAssignmentDBRepository::PROGRESS_FIELD_VQ_DATE => $field_factory->duration(
                $this->lng->txt(ilPRGAssignmentDBRepository::PROGRESS_FIELD_VQ_DATE)
            ),
            ilPRGAssignmentDBRepository::PROGRESS_FIELD_DEADLINE => $field_factory->duration(
                $this->lng->txt(ilPRGAssignmentDBRepository::PROGRESS_FIELD_DEADLINE)
            ),
        ];
    }
}
