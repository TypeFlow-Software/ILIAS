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

namespace ILIAS\StudyProgramme\Members;

use ilOrgUnitOperation;
use ilPRGPermissionsHelper;
use ilPRGProgress;
use ilStudyProgrammeAssessmentSettings;
use ilStudyProgrammeUserTableRow;

enum TableAction: string
{
    case SHOW_INDIVIDUAL_PLAN = 'show_individual_plan';
    case REMOVE_USER = 'remove_user';
    case UPDATE_FROM_CURRENT_PLAN = 'update_from_current_plan';
    case CHANGE_DEADLINE = 'change_deadline';
    case CHANGE_EXPIRE_DATE = 'change_expire_date';
    case MARK_ACCREDITED = 'mark_accredited';
    case UNMARK_ACCREDITED = 'unmark_accredited';
    case ACKNOWLEDGE_COURSES = 'acknowledge_completed_courses';
    case MARK_RELEVANT = 'mark_relevant';
    case UNMARK_RELEVANT = 'unmark_relevant';
    case UPDATE_CERTIFICATE = 'update_certificate';
    case REMOVE_CERTIFICATE = 'remove_certificate';
    case MAIL_USER = 'mail_user';

    public const TYPE_SINGLE = 'single';
    public const TYPE_MULTI = 'multi';
    public const TYPE_STANDARD = 'standard';

    public static function fromCommand(string $cmd): ?self
    {
        foreach (self::cases() as $action) {
            if ($action->getCommand() === $cmd) {
                return $action;
            }
        }
        return null;
    }

    /**
     * @return string[]
     */
    public static function getUnsafeGetCommands(): array
    {
        return array_values(array_map(
            static fn(self $action): string => $action->getCommand(),
            array_filter(
                self::cases(),
                static fn(self $action): bool => $action->isUnsafeGetCommand()
            )
        ));
    }

    public function getCommand(): string
    {
        return match ($this) {
            self::SHOW_INDIVIDUAL_PLAN => 'showIndividualPlan',
            self::REMOVE_USER => 'removeUser',
            self::UPDATE_FROM_CURRENT_PLAN => 'updateFromCurrentPlan',
            self::CHANGE_DEADLINE => 'changeDeadline',
            self::CHANGE_EXPIRE_DATE => 'changeExpireDate',
            self::MARK_ACCREDITED => 'markAccredited',
            self::UNMARK_ACCREDITED => 'unmarkAccredited',
            self::ACKNOWLEDGE_COURSES => 'acknowledgeCourses',
            self::MARK_RELEVANT => 'markRelevant',
            self::UNMARK_RELEVANT => 'markNotRelevant',
            self::UPDATE_CERTIFICATE => 'updateCertificate',
            self::REMOVE_CERTIFICATE => 'removeCertificate',
            self::MAIL_USER => 'mailUserMulti',
        };
    }

    public function getTableActionType(): string
    {
        return match ($this) {
            self::SHOW_INDIVIDUAL_PLAN => self::TYPE_SINGLE,
            self::MAIL_USER => self::TYPE_MULTI,
            default => self::TYPE_STANDARD,
        };
    }

    public function isAsync(): bool
    {
        return match ($this) {
            self::REMOVE_USER,
            self::UPDATE_FROM_CURRENT_PLAN,
            self::UPDATE_CERTIFICATE,
            self::REMOVE_CERTIFICATE => true,
            default => false,
        };
    }

    // check if action changes data directly
    public function isUnsafeGetCommand(): bool
    {
        return match ($this) {
            self::MARK_ACCREDITED,
            self::UNMARK_ACCREDITED,
            self::MARK_RELEVANT,
            self::UNMARK_RELEVANT => true,
            default => false,
        };
    }

    private function getRequiredOperation(): string
    {
        return match ($this) {
            self::SHOW_INDIVIDUAL_PLAN => ilOrgUnitOperation::OP_VIEW_INDIVIDUAL_PLAN,
            self::REMOVE_USER,
            self::MAIL_USER => ilOrgUnitOperation::OP_MANAGE_MEMBERS,
            default => ilOrgUnitOperation::OP_EDIT_INDIVIDUAL_PLAN,
        };
    }

    private function requiresCertificate(): bool
    {
        return match ($this) {
            self::UPDATE_CERTIFICATE,
            self::REMOVE_CERTIFICATE => true,
            default => false,
        };
    }

    public function isAvailable(ilPRGPermissionsHelper $permissions, bool $certificate_active): bool
    {
        if (!$certificate_active && $this->requiresCertificate()) {
            return false;
        }
        return $permissions->may($this->getRequiredOperation());
    }

    public function getActionLabel(): string
    {
        return match ($this) {
            self::MAIL_USER => 'prg_multi_mail_user',
            default => 'prg_' . $this->value,
        };
    }

    public function allowActionForRecord(ilStudyProgrammeUserTableRow $row): bool
    {
        $is_root = $row->isRootProgress();
        $status = $row->getStatusRaw();

        return match ($this) {
            self::SHOW_INDIVIDUAL_PLAN,
            self::REMOVE_USER,
            self::UPDATE_FROM_CURRENT_PLAN,
            self::CHANGE_DEADLINE,
            self::CHANGE_EXPIRE_DATE => $is_root,
            self::MARK_ACCREDITED,
            self::ACKNOWLEDGE_COURSES => $status === ilPRGProgress::STATUS_IN_PROGRESS,
            self::UNMARK_ACCREDITED => $status === ilPRGProgress::STATUS_ACCREDITED,
            self::UNMARK_RELEVANT => !$is_root && in_array(
                $status,
                [ilPRGProgress::STATUS_IN_PROGRESS, ilPRGProgress::STATUS_ACCREDITED],
                true
            ),
            self::MARK_RELEVANT => $status === ilPRGProgress::STATUS_NOT_RELEVANT
                && $row->getNodeLifecycleStatus() === ilStudyProgrammeAssessmentSettings::STATUS_ACTIVE,
            self::UPDATE_CERTIFICATE,
            self::REMOVE_CERTIFICATE => in_array(
                $status,
                [ilPRGProgress::STATUS_COMPLETED, ilPRGProgress::STATUS_ACCREDITED],
                true
            ),
            self::MAIL_USER => true,
        };
    }
}
