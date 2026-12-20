<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Wirechat\Wirechat\Enums\MessageType;
use Wirechat\Wirechat\Events\MessageCreated;
use Wirechat\Wirechat\Facades\Wirechat;
use Wirechat\Wirechat\Jobs\NotifyParticipants;
use Wirechat\Wirechat\Livewire\Chat\Chat;
use Wirechat\Wirechat\Models\Attachment;
use Wirechat\Wirechat\Models\Message;
use Workbench\App\Models\User;

class ChatWithSendHook extends Chat
{
    public static array $sendHookCalls = [];

    protected function dispatchMessageCreatedEvent(Message $message): void
    {
        self::$sendHookCalls[] = [
            'type' => $message->type,
            'loaded' => $this->loadedMessages->flatten(1)->pluck('type')->all(),
        ];
    }
}

it('keeps the send hook in its original order relative to loaded messages', function (bool $withAttachments) {
    config()->set('wirechat.storage.disk', 'attachments');
    Storage::fake('attachments');
    ChatWithSendHook::$sendHookCalls = [];
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());

    $chat = Livewire::actingAs($sender)
        ->test(ChatWithSendHook::class, ['conversation' => $conversation->id])
        ->set('body', 'Text sent to the chat');

    if ($withAttachments) {
        $chat->set('files', [
            UploadedFile::fake()->create('first.pdf'),
            UploadedFile::fake()->create('second.pdf'),
        ]);
    }

    $chat->call('sendMessage')->assertSee('Text sent to the chat');

    $attachments = $withAttachments ? [MessageType::ATTACHMENT, MessageType::ATTACHMENT] : [];
    $calls = array_fill(0, count($attachments), ['type' => MessageType::ATTACHMENT, 'loaded' => []]);
    $calls[] = ['type' => MessageType::TEXT, 'loaded' => [...$attachments, MessageType::TEXT]];

    expect(ChatWithSendHook::$sendHookCalls)->toBe($calls);
})->with(['text only' => false, 'attachments with a caption' => true]);

it('rolls back the entire send when an attachment or its caption fails to persist', function (string $failedWrite) {
    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());

    Event::fake([MessageCreated::class]);
    Queue::fake([NotifyParticipants::class]);

    $failure = new RuntimeException('Simulated send failure');
    $attachmentCount = 0;
    Attachment::creating(function () use ($failure, &$failedWrite, &$attachmentCount) {
        if (++$attachmentCount === (int) $failedWrite) {
            throw $failure;
        }
    });
    Message::creating(function (Message $message) use ($failure, &$failedWrite) {
        if ($failedWrite === 'caption' && $message->body === 'A caption') {
            throw $failure;
        }
    });

    $request = Livewire::actingAs($sender)
        ->test(Chat::class, ['conversation' => $conversation->id])
        ->set('files', [
            UploadedFile::fake()->create('first.pdf'),
            UploadedFile::fake()->create('second.pdf'),
        ])
        ->set('body', 'A caption');

    $this->withoutExceptionHandling();
    expect(fn () => $request->call('sendMessage'))->toThrow(RuntimeException::class, $failure->getMessage());

    expect([
        'messages' => $conversation->messages()->count(),
        'attachments' => Attachment::count(),
        'stored files' => count($disk->allFiles(Wirechat::storage()->attachmentsDirectory())),
    ])->toBe(['messages' => 0, 'attachments' => 0, 'stored files' => 0]);

    Event::assertNotDispatched(MessageCreated::class);
    Queue::assertNotPushed(NotifyParticipants::class);

    $failedWrite = null;
    $request->call('sendMessage')->assertSet('files', [])->assertSet('body', null);

    expect($conversation->messages()->count())->toBe(3)
        ->and(Attachment::count())->toBe(2)
        ->and($disk->allFiles(Wirechat::storage()->attachmentsDirectory()))->toHaveCount(2);

    Event::assertDispatchedTimes(MessageCreated::class, 3);
    Queue::assertPushed(NotifyParticipants::class, 3);
})->with(['first attachment' => '1', 'second attachment' => '2', 'caption' => 'caption']);

it('keeps committed attachments when an after-commit observer fails', function () {
    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());

    Attachment::created(function (Attachment $attachment) {
        $attachment->getConnection()->afterCommit(static function () {
            throw new RuntimeException('Simulated post-commit failure');
        });
    });

    $request = Livewire::actingAs($sender)
        ->test(Chat::class, ['conversation' => $conversation->id])
        ->set('files', [UploadedFile::fake()->create('report.pdf')]);

    $this->withoutExceptionHandling();
    expect(fn () => $request->call('sendMessage'))
        ->toThrow(RuntimeException::class, 'Simulated post-commit failure');

    expect($conversation->messages()->count())->toBe(1);
    $disk->assertExists(Attachment::sole()->file_path);
});

it('does not persist messages when the configured disk reports a write failure', function () {
    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $storage = Mockery::mock($disk);
    $storage->shouldReceive('put')->once()->andReturnUsing(function ($path, $contents) use ($disk) {
        // The adapter may write the file and close the stream before reporting failure.
        $disk->put($path, $contents);
        fclose($contents);

        return false;
    });
    Storage::set('attachments', $storage);

    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());
    Event::fake([MessageCreated::class]);
    Queue::fake([NotifyParticipants::class]);

    $request = Livewire::actingAs($sender)
        ->test(Chat::class, ['conversation' => $conversation->id])
        ->set('files', [UploadedFile::fake()->create('report.pdf')])
        ->set('body', 'A caption');

    $this->withoutExceptionHandling();
    expect(fn () => $request->call('sendMessage'))
        ->toThrow(RuntimeException::class, 'Unable to store a chat attachment.');

    expect($conversation->messages()->count())->toBe(0)
        ->and(Attachment::count())->toBe(0)
        ->and($disk->allFiles(Wirechat::storage()->attachmentsDirectory()))->toBeEmpty();

    Event::assertNotDispatched(MessageCreated::class);
    Queue::assertNotPushed(NotifyParticipants::class);
});

it('defers notifications until the surrounding transaction commits', function () {
    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());
    Event::fake([MessageCreated::class]);
    Queue::fake([NotifyParticipants::class]);

    DB::transaction(function () use ($sender, $conversation) {
        Livewire::actingAs($sender)
            ->test(Chat::class, ['conversation' => $conversation->id])
            ->set('files', [UploadedFile::fake()->create('report.pdf')])
            ->set('body', 'A caption')
            ->call('sendMessage');

        Event::assertNotDispatched(MessageCreated::class);
        Queue::assertNotPushed(NotifyParticipants::class);
    });

    expect($conversation->messages()->count())->toBe(2)
        ->and(Attachment::count())->toBe(1);

    $disk->assertExists(Attachment::firstOrFail()->file_path);
    Event::assertDispatchedTimes(MessageCreated::class, 2);
    Queue::assertPushed(NotifyParticipants::class, 2);
});

it('cleans up uploads if a surrounding transaction rolls back', function (bool $withSavepoint) {
    if (! method_exists(DB::connection(), 'afterRollBack')) {
        $this->markTestSkipped('The database connection does not support rollback callbacks.');
    }

    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());
    Event::fake([MessageCreated::class]);
    Queue::fake([NotifyParticipants::class]);

    DB::beginTransaction();

    try {
        $send = function () use ($sender, $conversation) {
            Livewire::actingAs($sender)
                ->test(Chat::class, ['conversation' => $conversation->id])
                ->set('files', [UploadedFile::fake()->create('report.pdf')])
                ->call('sendMessage');
        };

        if ($withSavepoint) {
            DB::transaction($send);
        } else {
            $send();
        }

        $disk->assertExists(Attachment::firstOrFail()->file_path);
    } finally {
        DB::rollBack();
    }

    expect($conversation->messages()->count())->toBe(0)
        ->and(Attachment::count())->toBe(0)
        ->and($disk->allFiles(Wirechat::storage()->attachmentsDirectory()))->toBeEmpty();

    Event::assertNotDispatched(MessageCreated::class);
    Queue::assertNotPushed(NotifyParticipants::class);
})->with(['directly' => false, 'after a savepoint commits' => true]);
