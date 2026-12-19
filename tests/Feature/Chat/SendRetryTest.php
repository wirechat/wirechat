<?php

use Illuminate\Cache\ArrayStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Wirechat\Wirechat\Events\MessageCreated;
use Wirechat\Wirechat\Facades\Wirechat;
use Wirechat\Wirechat\Jobs\NotifyParticipants;
use Wirechat\Wirechat\Livewire\Chat\Chat;
use Wirechat\Wirechat\Models\Attachment;
use Workbench\App\Models\User;

test('retrying after a successful send with a lost response keeps one batch', function (bool $withAttachment) {
    config()->set('wirechat.storage.disk', 'attachments');
    $disk = Storage::fake('attachments');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());
    Event::fake([MessageCreated::class]);
    Queue::fake([NotifyParticipants::class]);

    $chat = Livewire::actingAs($sender)->test(Chat::class, ['conversation' => $conversation->id]);
    if ($withAttachment) {
        $chat->set('files', [UploadedFile::fake()->create('report.pdf')]);
    }

    $request = ['components' => [[
        'snapshot' => json_encode($chat->snapshot, JSON_THROW_ON_ERROR),
        'updates' => ['body' => 'Retry the same send'],
        'calls' => [['method' => 'sendMessage', 'params' => []]],
    ]]];

    $this->postJson(Livewire::getUpdateUri(), $request, ['X-Livewire' => 'true'])->assertOk();
    $messageCount = $withAttachment ? 2 : 1;
    expect($conversation->messages()->count())->toBe($messageCount);

    // The browser retries with its original snapshot when it loses the response.
    $response = $this->postJson(Livewire::getUpdateUri(), $request, ['X-Livewire' => 'true'])->assertOk();
    $attachmentCount = $withAttachment ? 1 : 0;

    expect($conversation->messages()->count())->toBe($messageCount)
        ->and(Attachment::count())->toBe($attachmentCount)
        ->and($disk->allFiles(Wirechat::storage()->attachmentsDirectory()))->toHaveCount($attachmentCount)
        ->and($response->json('components.0.effects.html'))->toContain('Retry the same send');

    Event::assertDispatchedTimes(MessageCreated::class, $messageCount);
    Queue::assertPushed(NotifyParticipants::class, $messageCount);
})->with(['text only' => false, 'attachment and caption' => true]);

test('sending still works if the configured cache cannot acquire a lock', function () {
    config()->set('cache.limiter', 'array');
    config()->set('cache.default', 'unavailable-send-lock');
    Cache::extend('unavailable-send-lock', function () {
        $store = Mockery::mock(ArrayStore::class);
        $store->shouldReceive('lock')->once()->andThrow(new RuntimeException('Cache lock unavailable'));

        return Cache::repository($store);
    });

    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());

    Livewire::actingAs($sender)
        ->test(Chat::class, ['conversation' => $conversation->id])
        ->set('body', 'Send without a cache lock')
        ->call('sendMessage')
        ->assertSet('body', null);

    expect($conversation->messages()->pluck('body')->all())->toBe(['Send without a cache lock']);
});

test('acknowledged sends can intentionally repeat identical text', function () {
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());

    Livewire::actingAs($sender)
        ->test(Chat::class, ['conversation' => $conversation->id])
        ->set('body', 'Same message')
        ->call('sendMessage')
        ->assertSet('body', null)
        ->set('body', 'Same message')
        ->call('sendMessage')
        ->assertSet('body', null);

    expect($conversation->messages()->pluck('body')->all())->toBe(['Same message', 'Same message']);
});

test('a retry uses the existing cache for ten minutes', function () {
    config()->set('cache.default', 'array');
    $sender = User::factory()->create();
    $conversation = $sender->createConversationWith(User::factory()->create());
    $chat = Livewire::actingAs($sender)->test(Chat::class, ['conversation' => $conversation->id]);
    $request = ['components' => [[
        'snapshot' => json_encode($chat->snapshot, JSON_THROW_ON_ERROR),
        'updates' => ['body' => 'Retry window fixture'],
        'calls' => [['method' => 'sendMessage', 'params' => []]],
    ]]];

    $this->postJson(Livewire::getUpdateUri(), $request, ['X-Livewire' => 'true'])->assertOk();
    $this->travel(9)->minutes();
    $this->postJson(Livewire::getUpdateUri(), $request, ['X-Livewire' => 'true'])->assertOk();
    expect($conversation->messages()->count())->toBe(1);

    $this->travel(2)->minutes();
    $this->postJson(Livewire::getUpdateUri(), $request, ['X-Livewire' => 'true'])->assertOk();
    expect($conversation->messages()->count())->toBe(2);
});
