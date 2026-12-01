<?php

use App\Notifications\CompanyInvitationNotification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

test('invitation delivery is encrypted queued and scheduled after commit', function () {
    Queue::fake([SendQueuedNotifications::class]);
    Notification::route('mail', 'staff@example.com')->notify(new CompanyInvitationNotification('Circuit Shop', 'secret-test-token'));

    Queue::assertPushed(SendQueuedNotifications::class, function ($job) {
        return $job->shouldBeEncrypted && $job->afterCommit && $job->notification->token === 'secret-test-token';
    });
});

test('invitation mail escapes company names and links to the acceptance screen', function () {
    $notification = new CompanyInvitationNotification('Shop <script>alert(1)</script>', 'test-token');
    $mail = $notification->toMail(new stdClass);
    expect($mail->actionUrl)->toBe(route('invitations.show', 'test-token'));
    expect((string) $mail->render())->toContain('&lt;script&gt;')->not->toContain('<script>alert(1)</script>');
});

test('queued invitations cannot leak links if a worker is reconfigured to use log mail', function () {
    config(['mail.default' => 'log']);
    $notification = new CompanyInvitationNotification('Circuit Shop', 'secret-test-token');

    expect(fn () => $notification->toMail(new stdClass))->toThrow(LogicException::class, 'Configure a private mail transport');
});
