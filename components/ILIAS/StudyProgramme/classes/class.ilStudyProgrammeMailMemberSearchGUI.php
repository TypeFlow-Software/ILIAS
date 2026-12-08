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

use ILIAS\UI\URLBuilder;
use ILIAS\UI\URLBuilderToken;

class ilStudyProgrammeMailMemberSearchGUI
{
    protected ilCtrl $ctrl;
    protected ilGlobalTemplateInterface $tpl;
    protected ilLanguage $lng;
    protected ilAccessHandler $access;
    protected ILIAS\HTTP\Wrapper\WrapperFactory $http_wrapper;
    protected ILIAS\Refinery\Factory $refinery;

    protected array $assignments = [];
    protected array $user_ids = [];
    protected ilPRGPermissionsHelper $permission_helper;
    private ?string $back_target = null;

    protected ?URLBuilder $table_url_builder = null;
    protected ?URLBuilderToken $table_row_id_token = null;

    public function __construct(
        ilCtrl $ctrl,
        ilGlobalTemplateInterface $tpl,
        ilLanguage $lng,
        ilAccessHandler $access,
        ILIAS\HTTP\Wrapper\WrapperFactory $http_wrapper,
        ILIAS\Refinery\Factory $refinery,
        ilPRGPermissionsHelper $permission_helper,
        protected int $context_prg_obj_id,
        protected ilPRGMessagePrinter $messages,
        protected ILIAS\UI\Factory $ui_factory,
        protected ILIAS\UI\Renderer $ui_renderer,
        protected ILIAS\Data\Factory $data_factory,
        protected Psr\Http\Message\ServerRequestInterface $request,
    ) {
        $this->ctrl = $ctrl;
        $this->tpl = $tpl;
        $this->lng = $lng;
        $this->access = $access;
        $this->http_wrapper = $http_wrapper;
        $this->refinery = $refinery;
        $this->permission_helper = $permission_helper;

        $this->lng->loadLanguageModule('mail');
        $this->lng->loadLanguageModule('search');
    }

    public function getAssignments(): array
    {
        return $this->assignments;
    }

    public function setAssignments(array $assignments): void
    {
        $this->assignments = $assignments;
    }

    public function getBackTarget(): ?string
    {
        return $this->back_target;
    }

    public function setBackTarget(string $target): void
    {
        $this->back_target = $target;
    }

    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd();

        $this->ctrl->setReturn($this, '');

        switch ($cmd) {
            case 'showSelectableUsers':
            case 'members':
                $this->showSelectableUsers();
                break;
            case 'sendMailToSelectedUsers':
                $this->user_ids = $this->retrieveUserIds();
                $this->sendMailToSelectedUsers();
                break;
            case 'mailUserMulti':
                $this->user_ids = array_keys($this->getProcessData());
                $this->sendMailToSelectedUsers();
                break;
            case 'cancel':
                $this->redirectToParent();
                break;
            default:
                throw new Exception('Unknown command ' . $cmd);
        }
    }

    protected function initTableURLBuilder(): void
    {
        if ($this->table_url_builder !== null) {
            return;
        }
        [$this->table_url_builder, $this->table_row_id_token] = (new URLBuilder(
            $this->data_factory->uri(ILIAS_HTTP_PATH . '/' . $this->ctrl->getLinkTarget($this, 'view'))
        ))->acquireParameter(['prg', 'mail'], 'usr_ids');
    }

    protected function showSelectableUsers(): void
    {
        $this->tpl->loadStandardTemplate();
        $this->initTableURLBuilder();
        $table = new ilStudyProgrammeMailMemberSearchTableGUI(
            $this,
            $this->getRootPrgObjId(),
            $this->getProcessData(),
            $this->ui_factory,
            $this->data_factory,
            $this->ctrl,
            $this->lng,
            $this->request,
            $this->table_url_builder,
            $this->table_row_id_token
        );

        $this->tpl->setContent($this->ui_renderer->render($table->getTable()));
    }

    protected function getProcessData(bool $show_foreign_assignment_messages = true): array
    {
        $data = [];
        $usr_ids = [];
        foreach ($this->getAssignments() as $assignment) {
            $usr_id = $assignment->getUserId();
            $name = ilObjUser::_lookupName($usr_id);
            $login = ilObjUser::_lookupLogin($usr_id);
            $publicName = $name['lastname'] . ', ' . $name['firstname'];
            $data[] = [
                'user_id' => $usr_id,
                'login' => $login,
                'name' => $publicName,
                'root_id' => $assignment->getRootId()
            ];
            $usr_ids[] = $usr_id;
        }

        $allowed_user_ids = $this->permission_helper->filterUserIds(
            array_unique($usr_ids),
            ilOrgUnitOperation::OP_MANAGE_MEMBERS
        );

        $ret = [];
        $foreign = $this->messages->getMessageCollection('mails_foreign_assignment');

        foreach ($data as $entry) {
            if (!in_array($entry['user_id'], $allowed_user_ids)) {
                continue;
            }
            if ($entry['root_id'] === $this->context_prg_obj_id) {
                $ret[$entry['user_id']] = $entry;
            } else {
                $foreign->add(false, 'foreign_assignment', $entry['name']);
            }
        }

        if ($show_foreign_assignment_messages && $foreign->hasErrors()) {
            $this->messages->showMessages($foreign);
        }


        return $ret;
    }

    protected function getPRGMembersGUI(): ilObjStudyProgrammeMembersGUI
    {
        return ilStudyProgrammeDIC::dic()['ilObjStudyProgrammeMembersGUI'];
    }

    protected function retrieveUserIds(): array
    {
        $this->initTableURLBuilder();
        $parameter = $this->table_row_id_token->getName();
        if (!$this->http_wrapper->query()->has($parameter)) {
            return [];
        }

        $ids = $this->http_wrapper->query()->retrieve(
            $parameter,
            $this->refinery->byTrying([
                $this->refinery->container()->mapValues($this->refinery->kindlyTo()->string()),
                $this->refinery->always([])
            ])
        );

        if ($ids === [ilStudyProgrammeMailMemberSearchTableGUI::ALL_OBJECTS]) {
            return array_keys($this->getProcessData(false));
        }

        return array_values(array_intersect(
            array_map(intval(...), array_filter($ids, ctype_digit(...))),
            array_keys($this->getProcessData(false))
        ));
    }

    protected function sendMailToSelectedUsers(): bool
    {
        $user_ids = $this->user_ids;
        if (!count($user_ids)) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("no_checkbox"));
            $this->showSelectableUsers();
            return false;
        }

        $rcps = array();
        foreach ($user_ids as $usr_id) {
            $rcps[] = ilObjUser::_lookupLogin($usr_id);
        }

        if (!count(array_filter($rcps))) {
            $this->tpl->setOnScreenMessage("failure", $this->lng->txt("no_checkbox"));
            $this->showSelectableUsers();
            return false;
        }
        ilMailFormCall::setRecipients($rcps);

        $members_gui = $this->getPRGMembersGUI();
        $this->ctrl->redirectToURL(ilMailFormCall::getRedirectTarget(
            $members_gui,
            'view',
            array(),
            array(
                'type' => 'new',
                'sig' => $this->createMailSignature()
            ),
            $this->generateContextArray()
        ));

        return true;
    }

    protected function generateContextArray(): array
    {
        $context_array = [];
        $ref_id = $this->getRootPrgRefId();
        $type = ilObject::_lookupType($ref_id, true);
        switch ($type) {
            case 'prg':
                if ($this->access->checkAccess('write', "", $ref_id)) {
                    $context_array = array(
                        ilMailFormCall::CONTEXT_KEY => ilStudyProgrammeMailTemplateContext::ID,
                        'ref_id' => $ref_id,
                        'ts' => time()
                    );
                }
                break;
        }
        return $context_array;
    }

    protected function redirectToParent(): void
    {
        $back_target = $this->getBackTarget();
        if (is_null($back_target)) {
            throw new LogicException("Can't redirect. No back target given.");
        }

        $this->ctrl->redirectToURL($back_target);
    }

    protected function createMailSignature(): string
    {
        $link = chr(13) . chr(10) . chr(13) . chr(10);
        $link .= $this->lng->txt('prg_mail_permanent_link');
        $link .= chr(13) . chr(10) . chr(13) . chr(10);
        $link .= ilLink::_getLink($this->getRootPrgRefId());
        return rawurlencode(base64_encode($link));
    }

    protected function getRootPrgRefId(): int
    {
        $assignments = $this->getAssignments();
        $assignment = array_shift($assignments);
        return ilObjStudyProgramme::getRefIdFor($assignment->getRootId());
    }

    protected function getRootPrgObjId(): int
    {
        $assignments = $this->getAssignments();
        $assignment = array_shift($assignments);
        return (int) $assignment->getRootId();
    }
}
