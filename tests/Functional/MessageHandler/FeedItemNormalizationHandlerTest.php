<?php

declare(strict_types=1);

namespace App\Tests\Functional\MessageHandler;

use App\Entity\Event;
use App\Message\EventMessage;
use App\Message\FeedItemNormalizationMessage;
use App\MessageHandler\FeedItemNormalizationHandler;
use App\Model\Feed\FeedConfiguration;
use App\Model\Feed\FeedItemData;
use App\Repository\FeedRepository;
use App\Service\ContentNormalizer;
use App\Service\TagsNormalizerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * How the feed normalization step makes the excerpt of a feed event.
 *
 * A kernel test, because FeedRepository is final and cannot be doubled.
 */
#[CoversClass(FeedItemNormalizationHandler::class)]
final class FeedItemNormalizationHandlerTest extends KernelTestCase
{
    /**
     * A feed item without an excerpt gets the full plain text of the description, also inside nested inline HTML.
     */
    public function testEmptyExcerptGetsFullTextOfDescription(): void
    {
        $item = $this->normalize(new FeedItemData('1', description: '<p>Hello <b>world</b> and more.</p>'));

        $this->assertSame('Hello world and more.', $item->excerpt);
    }

    /**
     * A long feed excerpt contains no HTML and is cut at a whole word with a maximum of 255 characters.
     */
    public function testLongExcerptIsPlainTextCutAtWholeWord(): void
    {
        $item = $this->normalize(new FeedItemData('1', excerpt: '<p><i>Hello</i></p><p>'.str_repeat('word ', 60).'</p>'));

        $excerpt = (string) $item->excerpt;
        $this->assertStringStartsWith('Hello word word', $excerpt);
        $this->assertStringNotContainsString('<', $excerpt);
        $this->assertLessThanOrEqual(Event::EXCERPT_MAX_LENGTH, mb_strlen($excerpt));
        $this->assertStringEndsWith(' word', $excerpt);
    }

    private function normalize(FeedItemData $item): FeedItemData
    {
        $container = self::getContainer();
        $contentNormalizer = $container->get(ContentNormalizer::class);
        $this->assertInstanceOf(ContentNormalizer::class, $contentNormalizer);
        $feedRepository = $container->get(FeedRepository::class);
        $this->assertInstanceOf(FeedRepository::class, $feedRepository);

        $dispatched = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;

            return new Envelope($message);
        });

        $handler = new FeedItemNormalizationHandler(
            $contentNormalizer,
            $bus,
            $this->createStub(TagsNormalizerInterface::class),
            $feedRepository,
            new NullLogger(),
        );
        $handler(new FeedItemNormalizationMessage(new FeedConfiguration('json', 'https://example.com', '', 'UTC', '', 'Y-m-d'), $item));

        $this->assertCount(1, $dispatched);
        $this->assertInstanceOf(EventMessage::class, $dispatched[0]);

        return $dispatched[0]->getFeedItemData();
    }
}
