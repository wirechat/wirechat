<?php

namespace Wirechat\Wirechat\Livewire\Chat\Group;

use Livewire\Attributes\Locked;
// use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Wirechat\Wirechat\Livewire\Concerns\HasPanel;
use Wirechat\Wirechat\Livewire\Concerns\ModalComponent;
use Wirechat\Wirechat\Models\Conversation;
use Wirechat\Wirechat\Models\Participant;

class Permissions extends ModalComponent
{
    use HasPanel;
    use WithFileUploads;

    private const EDITABLE_PERMISSIONS = [
        'allow_members_to_send_messages',
        'allow_members_to_add_others',
        'allow_members_to_invite_others_via_link',
        'allow_members_to_edit_group_info',
        'admins_must_approve_new_members',
    ];

    #[Locked]
    public Conversation $conversation;

    public $group;

    // #[Locked]
    protected ?Participant $authParticipant = null;

    public $users;

    public $search;

    public $selectedMembers;

    /* Permissions */
    public bool $allow_members_to_send_messages = false;

    public bool $allow_members_to_add_others = false;

    public bool $allow_members_to_invite_others_via_link = false;

    public bool $allow_members_to_edit_group_info = false;

    public bool $admins_must_approve_new_members = false;

    public static function closeModalOnEscape(): bool
    {

        return true;
    }

    public static function closeModalOnEscapeIsForceful(): bool
    {
        return false;
    }

    public static function modalAttributes(): array
    {
        return [
            'closeOnEscape' => true,
        ];
    }

    public function updating($field, $value)
    {
        $user = auth()->user();
        abort_unless($user !== null, 401);
        abort_unless(in_array($field, self::EDITABLE_PERMISSIONS, true) && is_bool($value), 422);

        $this->conversation->getConnection()->transaction(function () use ($user, $field, $value) {
            abort_unless($this->conversation->isGroup(), 403, 'This feature is only available for groups');
            abort_unless($user->belongsToConversation($this->conversation), 403, 'You do not have permission to access this resource');

            $participant = $this->conversation->participants()
                ->whereParticipantable($user)
                ->lockForUpdate()
                ->first();

            abort_unless($participant instanceof Participant && $participant->isOwner(), 403, 'You do not have permission to edit group permissions');

            $this->group = $this->conversation->group()->firstOrFail();
            $this->group->setAttribute($field, $value)->save();
        });

        $this->dispatch('refreshGroupInvites');
    }

    public function mount()
    {
        abort_unless(auth()->check(), 401);
        abort_unless(auth()->user()->belongsToConversation($this->conversation), 403, 'You do not have permission to access this resource');

        abort_unless($this->conversation->isOwner(auth()->user()), 403, 'You do not have permission to edit group permissions');

        abort_if($this->conversation->isPrivate(), 403, 'This feature is only available for groups');

        $this->group = $this->conversation->group;

        $this->setDefaultValues();
    }

    private function setDefaultValues(): void
    {

        $this->allow_members_to_send_messages = $this->group->allow_members_to_send_messages;
        $this->allow_members_to_add_others = $this->group->allow_members_to_add_others;
        $this->allow_members_to_invite_others_via_link = $this->group->allow_members_to_invite_others_via_link;
        $this->allow_members_to_edit_group_info = $this->group->allow_members_to_edit_group_info;
        $this->admins_must_approve_new_members = (bool) $this->group->admins_must_approve_new_members;

    }

    public function render()
    {

        // Pass data to the view
        return view('wirechat::livewire.chat.group.permissions', ['maxGroupMembers' => $this->panel()->getMaxGroupMembers()]);
    }
}
