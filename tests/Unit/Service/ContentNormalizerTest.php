<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Event;
use App\Service\ContentNormalizer;
use App\Tests\Utils\TestData;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(ContentNormalizer::class)]
final class ContentNormalizerTest extends KernelTestCase
{
    /**
     * @throws \Exception
     */
    public function testNormalization(): void
    {
        $service = $this->getContentNormalizerService();
        $normalized = $service->sanitize('<p>test<b>test<p><a href="http://aakb.dk/test.php"></a></p>');

        $this->assertSame('<p>test<b>test</b></p><p><b><a href="https://aakb.dk/test.php"></a></b></p>', $normalized);
    }

    /**
     * @throws \Exception
     */
    public function testNewlinesToHtml(): void
    {
        $service = $this->getContentNormalizerService();

        // Newlines are converted to <br> and preserved.
        $this->assertSame("line one<br>\nline two", $service->newlinesToHtml("line one\nline two"));

        // Content without newlines is left untouched.
        $this->assertSame('no breaks here', $service->newlinesToHtml('no breaks here'));
    }

    /**
     * @throws \Exception
     */
    public function testTrimLength(): void
    {
        $service = $this->getContentNormalizerService();

        // Test split on word boundaries.
        $trimmed = $service->trimLength(TestData::LONG_STRING, 255);
        $this->assertLessThanOrEqual(255, mb_strlen($trimmed));
        $this->assertStringEndsWith('It', $trimmed);
        $this->assertStringEndsNotWith(' ', $trimmed);

        // Test split without limiting to word boundaries.
        $trimmed = $service->trimLength(TestData::LONG_STRING, 255, false);
        $this->assertSame(255, mb_strlen($trimmed));
        $this->assertStringEndsWith('surv', $trimmed);
        $this->assertStringEndsNotWith(' ', $trimmed);
    }

    /**
     * @throws \Exception
     */
    public function testHtmlToExcerpt(): void
    {
        $service = $this->getContentNormalizerService();

        // Tags are removed, inline elements do not add spaces, and entities are decoded.
        $this->assertSame('Hello world & "more".', $service->htmlToExcerpt('<p>Hello <b>world</b> &amp; &quot;more&quot;.</p>'));

        // Block elements are separated by one space, and whitespace is collapsed.
        $this->assertSame('One Two Three Four', $service->htmlToExcerpt("<h2>One</h2><p>Two<br>Three</p>\n\n<ul><li>Four</li></ul>"));

        // Long text is cut at a whole word with a maximum of 255 characters.
        $excerpt = $service->htmlToExcerpt('<p>'.TestData::LONG_STRING.'</p>');
        $this->assertLessThanOrEqual(Event::EXCERPT_MAX_LENGTH, mb_strlen($excerpt));
        $this->assertSame(255, Event::EXCERPT_MAX_LENGTH);
        $this->assertStringEndsWith('It', $excerpt);
    }

    /**
     * Helper function to bootstrap the service tested.
     *
     * @return ContentNormalizer
     *   The service
     *
     * @throws \Exception
     */
    private function getContentNormalizerService(): ContentNormalizer
    {
        self::bootKernel();
        $container = ContentNormalizerTest::getContainer();

        return $container->get(ContentNormalizer::class);
    }
}
