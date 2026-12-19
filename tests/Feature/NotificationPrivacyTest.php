<?php

use Illuminate\Broadcasting\Broadcasters\LogBroadcaster;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Wirechat\Wirechat\Events\NotifyParticipant;
use Wirechat\Wirechat\Jobs\NotifyParticipants;
use Wirechat\Wirechat\Models\Conversation;
use Workbench\App\Models\User;

class NotificationTestRecipient extends User
{
    protected $table = 'users';

    public function canAccessConversation(Conversation $conversation): bool
    {
        return $this->name !== 'Restricted recipient' && parent::canAccessConversation($conversation);
    }
}

test('notification jobs and broadcasts honor current conversation access', function () {
    $sender = User::factory()->create();
    $recipient = NotificationTestRecipient::findOrFail(User::factory()->create()->getKey());
    $conversation = $sender->createGroup('Test group');
    $participant = $conversation->addParticipant($recipient);
    $message = $sender->sendMessageTo($conversation, 'Chat content');
    $job = new NotifyParticipants($conversation, $message);
    $event = new NotifyParticipant($participant, $message);

    expect($event->broadcastWhen())->toBeTrue();

    $recipient->update(['name' => 'Restricted recipient']);

    Event::fake([NotifyParticipant::class]);
    $job->handle();

    Event::assertNotDispatched(NotifyParticipant::class);
    expect($event->broadcastWhen())->toBeFalse()
        ->and((new NotifyParticipant($recipient, $message))->broadcastWhen())->toBeFalse();
});

test('authorized notifications still deliver the existing payload and preferences', function () {
    $recorder = new class(app('log')) extends LogBroadcaster
    {
        public array $notifications = [];

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            $this->notifications[] = [
                'event' => $event,
                'payload' => json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR),
            ];
        }
    };

    config()->set('broadcasting.default', 'recording');
    config()->set('broadcasting.connections.recording', ['driver' => 'recording']);
    Broadcast::extend('recording', fn () => $recorder);

    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $recipient->wirechatSettings()->create(['data' => ['notification_previews_enabled' => false]]);
    $conversation = $sender->createGroup('Test group');
    $participant = $conversation->addParticipant($recipient);
    $message = $sender->sendMessageTo($conversation, 'Chat content');

    (new NotifyParticipants($conversation, $message))->handle();

    expect($recorder->notifications)->toHaveCount(1)
        ->and($recorder->notifications[0]['event'])->toBe(NotifyParticipant::class);

    $payload = $recorder->notifications[0]['payload'];

    expect($payload['message']['id'])->toBe($message->getKey())
        ->and($payload['message']['conversation_id'])->toBe($conversation->getKey())
        ->and($payload['message']['body'])->toBe('Chat content')
        ->and($payload['message']['sendable']['id'])->toBe($sender->getKey())
        ->and($payload['notification'])->toBe([
            'enabled' => true,
            'show_preview' => false,
            'conversation_name' => 'Test group',
            'conversation_avatar_url' => null,
        ])
        ->and($payload['is_request'])->toBeFalse();

    $participant->update(['exited_at' => now()]);

    event(new NotifyParticipant($recipient, $message));
    (new NotifyParticipants($conversation, $message))->handle();

    expect($recorder->notifications)->toHaveCount(1);
});

test('a pending message request can still notify its recipient', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $conversation = $sender->sendMessageRequestTo($recipient);
    $message = $sender->sendMessageTo($conversation, 'Request content');

    $event = new NotifyParticipant($recipient, $message);
    $payload = $event->broadcastWith();

    expect($event->broadcastWhen())->toBeTrue()
        ->and($payload['is_request'])->toBeTrue()
        ->and($payload['message']['body'])->toBe('Request content');
});
