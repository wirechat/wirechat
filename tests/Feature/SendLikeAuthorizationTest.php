<?php

use Livewire\Livewire;
use Wirechat\Wirechat\Livewire\Chat\Chat as ChatBox;
use Wirechat\Wirechat\Models\Message;
use Workbench\App\Models\User;

// Regression test: sendLike() must enforce the same canSendMessageTo() recipient check that
// sendMessage() enforces. The conversation is created while sending is still allowed, then the
// recipient is denied, mirroring the existing canSendMessageTo deny tests. The Livewire action
// is reachable on the server even though the heart button is hidden in the composer, so the
// server-side guard is what prevents the message.
test('it aborts sendLike when canSendMessageTo denies the recipient', function () {
    $auth = User::factory()->create();
    $receiver = User::factory()->create();

    $conversation = $auth->createConversationWith($receiver);

    User::$wirechatMessageDenyList[(string) $auth->getKey()] = [(string) $receiver->getKey()];

    Livewire::actingAs($auth)->test(ChatBox::class, ['conversation' => $conversation->id])
        ->call('sendLike')
        ->assertStatus(403);

    expect(Message::where('body', '❤️')->exists())->toBe(false);

    unset(User::$wirechatMessageDenyList[(string) $auth->getKey()]);
});
