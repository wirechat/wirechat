<?php

namespace Wirechat\Wirechat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Wirechat\Wirechat\Models\Conversation;
use Wirechat\Wirechat\Tests\TestCase;
use Workbench\App\Models\User;

class MySqlConversationSnapshotTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $socket = getenv('WIRECHAT_MYSQL_TEST_SOCKET');

        if (! $socket || ! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('Set WIRECHAT_MYSQL_TEST_SOCKET to use a disposable local MySQL server with a wirechat_mysql_test database.');
        }

        $connection = [
            'driver' => 'mysql',
            'host' => 'localhost',
            'unix_socket' => $socket,
            'database' => 'wirechat_mysql_test',
            'username' => getenv('WIRECHAT_MYSQL_TEST_USERNAME') ?: 'root',
            'password' => getenv('WIRECHAT_MYSQL_TEST_PASSWORD') ?: '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];

        $app['config']->set('database.connections.testbench', $connection);
        $app['config']->set('database.connections.mysql_test_writer', $connection);
    }

    public function test_reuses_and_accepts_a_request_committed_after_the_outer_transaction_read(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $reader = DB::connection();
        $reader->statement('set session transaction isolation level repeatable read');

        $reader->transaction(function () use ($sender, $recipient) {
            $this->assertSame(0, Conversation::withoutGlobalScopes()->count());

            DB::setDefaultConnection('mysql_test_writer');

            try {
                $request = User::findOrFail($sender->getKey())
                    ->sendMessageRequestTo(User::findOrFail($recipient->getKey()));
            } finally {
                DB::setDefaultConnection('testbench');
            }

            $this->assertNotNull($request);
            $this->assertSame(0, Conversation::withoutGlobalScopes()->count());
            $this->assertSame($request->getKey(), $recipient->createConversationWith($sender)?->getKey());
        });

        $conversation = Conversation::withoutGlobalScopes()->sole();
        $this->assertSame(2, $conversation->participants()->count());
        $this->assertSame(0, $conversation->pendingMessageRequests()->count());
    }
}
