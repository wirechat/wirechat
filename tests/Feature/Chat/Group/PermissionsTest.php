<?php

use Livewire\Livewire;
use Wirechat\Wirechat\Enums\ParticipantRole;
use Wirechat\Wirechat\Livewire\Chat\Group\Permissions;
use Wirechat\Wirechat\Models\Conversation;
use Workbench\App\Models\User;

test('user must be authenticated', function () {

    $conversation = Conversation::factory()->create();
    Livewire::test(Permissions::class, ['conversation' => $conversation])
        ->assertStatus(401);
});

test('aborts if user doest not belog to conversation', function () {

    $auth = User::factory()->create(['id' => '345678']);

    $conversation = Conversation::factory()->create();
    Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
        ->assertStatus(403);
});

test('aborts if conversation is private', function () {

    $auth = User::factory()->create(['id' => '345678']);
    $receiver = User::factory()->create();

    $conversation = $auth->createConversationWith($receiver);
    Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
        ->assertStatus(403, 'This feature is only available for groups');
});

test('it aborts if auth is not owner', function () {

    $auth = User::factory()->create(['id' => '345678']);
    $receiver = User::factory()->create();

    $conversation = $auth->createGroup('Test');
    $conversation->addParticipant($receiver);

    Livewire::actingAs($receiver)->test(Permissions::class, ['conversation' => $conversation])
        ->assertStatus(403, 'You do not have permission to edit group permissions');
});

test('permission updates require the current group owner', function () {
    $owner = User::factory()->create();
    $conversation = $owner->createGroup('Test');
    $initialValue = $conversation->group->allow_members_to_send_messages;

    $request = Livewire::actingAs($owner)->test(Permissions::class, ['conversation' => $conversation]);

    $conversation->participant($owner)->update(['role' => ParticipantRole::PARTICIPANT]);

    $request->set('allow_members_to_send_messages', ! $initialValue)->assertForbidden();

    expect($conversation->group->refresh()->allow_members_to_send_messages)->toBe($initialValue);
});

test('rejects non-boolean group permission values', function () {
    $owner = User::factory()->create();
    $conversation = $owner->createGroup('Test');
    $initialValue = $conversation->group->allow_members_to_send_messages;

    Livewire::actingAs($owner)->test(Permissions::class, ['conversation' => $conversation])
        ->set('allow_members_to_send_messages', 'false')
        ->assertStatus(422);

    expect($conversation->group->refresh()->allow_members_to_send_messages)->toBe($initialValue);
});

describe('Presence check', function () {

    test('title is set', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee('Permissions');
    });

    test('"Members can:" label is set', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee('Members can:');
    });

    test('"Edit Group Information" label ,desciption is set and property wired', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee(__('wirechat::chat.group.permissions.actions.edit_group_information.label'))
            ->assertSee(__('wirechat::chat.group.permissions.actions.edit_group_information.helper_text'))
            ->assertPropertyWired('allow_members_to_edit_group_info');
    });

    test('"Send messages "label is set and property wired', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee(__('wirechat::chat.group.permissions.actions.send_messages.label'))
            ->assertPropertyWired('allow_members_to_send_messages');
    });

    test('"Add other members" label is set and property wired', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee(__('wirechat::chat.group.permissions.actions.add_other_members.label'))
            ->assertPropertyWired('allow_members_to_add_others');
    });

    test('"Invite others via link" label is set and property wired', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->assertSee(__('wirechat::chat.group.permissions.actions.invite_others_via_link.label'))
            ->assertPropertyWired('allow_members_to_invite_others_via_link');
    });
});

describe('Actions', function () {

    test('it can toggle "allow_members_to_edit_group_info" permission', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        $request = Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation]);

        // toggle true
        $request->set('allow_members_to_edit_group_info', true);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_edit_group_info)->toBe(true);

        // toggle false
        $request->set('allow_members_to_edit_group_info', false);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_edit_group_info)->toBe(false);

    });

    test('it can toggle "allow_members_to_add_others" permission', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        $request = Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation]);

        // toggle true
        $request->set('allow_members_to_add_others', true);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_add_others)->toBe(true);

        // toggle false
        $request->set('allow_members_to_add_others', false);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_add_others)->toBe(false);

    });

    test('it can toggle "allow_members_to_invite_others_via_link" permission', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        $request = Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation]);

        $request->set('allow_members_to_invite_others_via_link', true);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_invite_others_via_link)->toBe(true);

        $request->set('allow_members_to_invite_others_via_link', false);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_invite_others_via_link)->toBe(false);

    });

    test('it can toggle "allow_members_to_send_messages" permission', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        $request = Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation]);

        // toggle true
        $request->set('allow_members_to_send_messages', true);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_send_messages)->toBe(true);

        // toggle false
        $request->set('allow_members_to_send_messages', false);
        $group = $conversation->group;
        $group->refresh();
        expect($group->allow_members_to_send_messages)->toBe(false);

    });

    test('it dispatches invite link refresh when admin approval changes', function () {

        $auth = User::factory()->create(['id' => '345678']);
        $receiver = User::factory()->create();

        $conversation = $auth->createGroup('Test');
        $conversation->addParticipant($receiver);

        Livewire::actingAs($auth)->test(Permissions::class, ['conversation' => $conversation])
            ->set('admins_must_approve_new_members', true)
            ->assertDispatched('refreshGroupInvites')
            ->set('admins_must_approve_new_members', false)
            ->assertDispatched('refreshGroupInvites');
    });
});
