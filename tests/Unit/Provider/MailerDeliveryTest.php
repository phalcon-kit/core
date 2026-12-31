<?php

declare(strict_types=1);

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

namespace PhalconKit\Tests\Unit\Provider;

use Phalcon\Events\Manager as EventsManager;
use Phalcon\Incubator\Mailer\Manager;
use Phalcon\Incubator\Mailer\Message;
use PhalconKit\Bootstrap\Config;
use PhalconKit\Di\Di;
use PhalconKit\Provider\Mailer\ServiceProvider;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

/** Deliver through the bundled mailer classes, PHPMailer, and a local sendmail stand-in. */
final class MailerDeliveryTest extends TestCase
{
    private string $directory = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/phalconkit-mail-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        file_put_contents($this->directory . '/sendmail', "#!/bin/sh\ncat > '" . $this->directory . "/message'\n");
        chmod($this->directory . '/sendmail', 0700);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testInMemoryAttachmentIsNeverReadAsAFilePath(): void
    {
        $message = (new Manager([
            'driver' => 'sendmail',
            'sendmail' => $this->directory . '/sendmail',
            'from' => ['email' => 'from@example.com', 'name' => 'Garden'],
        ]))->createMessage();
        $message->attachmentData(__FILE__, '0');

        $attachment = $message->getMessage()->getAttachments()[0];
        $this->assertSame(__FILE__, $attachment[0]);
        $this->assertSame('0', $attachment[2]);
        $this->assertTrue($attachment[5], 'The attachment holds data, not a path.');

        $this->expectException(\InvalidArgumentException::class);
        $message->attachmentData(__FILE__, '');
    }

    public function testMessageIsDeliveredWithItsPartsAndEvents(): void
    {
        $this->assertTrue(version_compare(PHPMailer::VERSION, '7.5.2', '>='));

        $events = new EventsManager();
        $sent = null;
        $events->attach('mailer:afterSend', static function ($event, $message, $data) use (&$sent): void {
            $sent = $data;
        });

        $di = new Di();
        $di->setShared('eventsManager', $events);
        $di->setShared('config', new Config(['mailer' => [
            'driver' => 'sendmail',
            'default' => ['from' => ['email' => 'from@example.com', 'name' => 'Garden']],
            'drivers' => ['sendmail' => ['sendmail' => $this->directory . '/sendmail']],
        ]]));
        (new ServiceProvider($di))->register($di);

        $mailer = $di->get('mailer');
        $this->assertInstanceOf(Manager::class, $mailer);
        $message = $mailer->createMessage()
            ->to('to@example.com', 'Reader')
            ->cc('cc@example.com')
            ->replyTo('reply@example.com')
            ->subject('Watering plan')
            ->content('<p>Water the plants</p>', Message::CONTENT_TYPE_HTML)
            ->contentAlternative('Water the plants')
            ->attachmentData('day,plant', 'plan.csv');

        // PHPMailer reports only the "To" recipients for this transport.
        $this->assertSame(1, $message->send(), $message->getLastError());
        $this->assertSame([1, []], $sent);

        $raw = (string) file_get_contents($this->directory . '/message');
        $this->assertStringContainsString('To: Reader <to@example.com>', $raw);
        $this->assertStringContainsString('From: Garden <from@example.com>', $raw);
        $this->assertStringContainsString('Cc: cc@example.com', $raw);
        $this->assertStringContainsString('Subject: Watering plan', $raw);
        $this->assertStringContainsString('<p>Water the plants</p>', $raw);
        $this->assertStringContainsString('Content-Type: text/plain', $raw);
        $this->assertStringContainsString('filename=plan.csv', $raw);
        $this->assertStringContainsString(base64_encode('day,plant'), $raw);
    }
}
