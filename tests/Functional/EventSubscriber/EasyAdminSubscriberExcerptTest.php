<?php

declare(strict_types=1);

namespace App\Tests\Functional\EventSubscriber;

use App\Entity\Event;
use App\EventSubscriber\EasyAdminSubscriber;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityPersistedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * How saving an event in the admin makes its excerpt.
 */
#[CoversClass(EasyAdminSubscriber::class)]
final class EasyAdminSubscriberExcerptTest extends KernelTestCase
{
    /**
     * An empty excerpt gets plain text from the HTML description, cut at a whole word.
     */
    public function testEmptyExcerptFallsBackToPlainTextDescription(): void
    {
        $description = '<p>Hello <b>world</b> &amp; more.</p><p>'.str_repeat('word ', 60).'</p>';
        $event = new Event()->setDescription($description);

        $this->subscriber()->beforeEntityPersisted(new BeforeEntityPersistedEvent($event));

        $excerpt = (string) $event->getExcerpt();
        $this->assertStringStartsWith('Hello world & more. word word', $excerpt);
        $this->assertStringNotContainsString('<', $excerpt);
        $this->assertLessThanOrEqual(Event::EXCERPT_MAX_LENGTH, mb_strlen($excerpt));
        $this->assertStringEndsWith(' word', $excerpt);
    }

    private function subscriber(): EasyAdminSubscriber
    {
        $subscriber = self::getContainer()->get(EasyAdminSubscriber::class);
        $this->assertInstanceOf(EasyAdminSubscriber::class, $subscriber);

        return $subscriber;
    }
}
