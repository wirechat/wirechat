<?php

use Livewire\Livewire;
use Wirechat\Wirechat\Livewire\Chat\Chat;
use Workbench\App\Models\User;

test('an open chat can catch up after a disconnect without losing its draft or duplicating messages', function () {
    $user = User::factory()->create();
    $peer = User::factory()->create();
    $conversation = $user->createConversationWith($peer);

    $chat = Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation->getKey()])
        ->set('body', 'Unsent draft')
        ->assertSet('canLoadNewer', false);

    $missed = $peer->sendMessageTo($conversation, 'Missed message');

    $chat->call('resyncConversation')
        ->assertSee('Missed message')
        ->assertSet('body', 'Unsent draft')
        ->call('resyncConversation')
        ->call('appendNewMessage', ['message' => [
            'conversation_id' => $conversation->getKey(),
            'id' => $missed->getKey(),
        ]]);

    expect($chat->get('loadedMessages')->flatten(1)->pluck('id')->all())->toBe([$missed->getKey()]);
});

test('resync keeps history loaded by scrolling while catching up on new messages', function () {
    $user = User::factory()->create();
    $peer = User::factory()->create();
    $conversation = $user->createConversationWith($peer);

    foreach (range(1, 25) as $index) {
        $peer->sendMessageTo($conversation, "History message {$index}");
    }

    $chat = Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation->getKey()])
        ->call('loadOlder')
        ->assertSet('anchorId', null);

    $loaded = $chat->get('loadedMessages')->flatten(1)->pluck('id')->all();
    expect($loaded)->toHaveCount(20);

    $chat->call('resyncConversation');
    expect($chat->get('loadedMessages')->flatten(1)->pluck('id')->all())->toBe($loaded);

    $missed = $peer->sendMessageTo($conversation, 'Missed while viewing history');
    $chat->call('resyncConversation')->call('resyncConversation');

    expect($chat->get('loadedMessages')->flatten(1)->pluck('id')->all())
        ->toBe([...$loaded, $missed->getKey()]);
});

test('a broadcast during reconnect catch-up does not skip earlier missed messages', function () {
    $user = User::factory()->create();
    $peer = User::factory()->create();
    $conversation = $user->createConversationWith($peer);
    $first = $peer->sendMessageTo($conversation, 'Already loaded');

    $chat = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation->getKey()]);
    $missedIds = [];
    foreach (range(1, 12) as $index) {
        $missedIds[] = $peer->sendMessageTo($conversation, "Missed message {$index}")->getKey();
    }

    $chat->call('resyncConversation')->assertSet('canLoadNewer', true);
    $chat->call('appendNewMessage', ['message' => [
        'conversation_id' => $conversation->getKey(),
        'id' => end($missedIds),
    ]])->assertSet('canLoadNewer', false);

    expect($chat->get('loadedMessages')->flatten(1)->pluck('id')->all())
        ->toBe([$first->getKey(), ...$missedIds]);
});

test('resync preserves a chat that is anchored to older history', function () {
    $user = User::factory()->create();
    $peer = User::factory()->create();
    $conversation = $user->createConversationWith($peer);
    $anchor = $peer->sendMessageTo($conversation, 'Earlier message');

    $chat = Livewire::actingAs($user)
        ->test(Chat::class, ['conversation' => $conversation->getKey()])
        ->call('jumpToMessage', $anchor->getKey());

    $peer->sendMessageTo($conversation, 'Missed message');

    $chat->call('resyncConversation')
        ->assertSet('anchorId', $anchor->getKey())
        ->assertSet('canLoadNewer', true)
        ->assertDontSee('Missed message')
        ->call('loadNewer')
        ->assertSee('Missed message');
});

test('resync closes a conversation when the signed-in user loses access', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $conversation = $owner->createGroup('Test group');
    $participant = $conversation->addParticipant($member);

    $chat = Livewire::actingAs($member)
        ->test(Chat::class, ['conversation' => $conversation->getKey(), 'widget' => true]);

    $participant->update(['exited_at' => now()]);

    $chat->call('resyncConversation')->assertDispatched('close-chat');
});
