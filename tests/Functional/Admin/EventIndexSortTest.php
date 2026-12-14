<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\EventCrudController;
use App\Controller\Admin\MyEventCrudController;
use App\DataFixtures\OrganizationFixtures;
use App\Entity\Event;
use App\Entity\Occurrence;
use App\Tests\Fixtures\TestEventFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the first and last occurrence columns in the event index.
 */
final class EventIndexSortTest extends AbstractAdminTestCase
{
    /** @var array<string, int> event id by title */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
            TestEventFixtures::class,
        ]);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        // First start order: A1 < B1 < A2. Last end order: A2 < A1 < B1.
        $occurrences = [
            'Org A Event 1' => [['2027-01-01 10:00', '2027-01-01 12:00'], ['2027-03-01 10:00', '2027-03-01 12:00']],
            'Org A Event 2' => [['2027-01-15 23:30', '2027-01-16 01:00']],
            'Org B Event 1' => [['2027-01-10 10:00', '2027-01-10 12:00'], ['2027-06-01 10:00', '2027-06-01 12:00']],
        ];
        foreach ($occurrences as $title => $periods) {
            $event = $em->getRepository(Event::class)->findOneBy(['title' => $title]);
            $this->assertInstanceOf(Event::class, $event);
            $this->ids[$title] = (int) $event->getId();
            foreach ($periods as [$start, $end]) {
                $occurrence = new Occurrence()
                    ->setStart(new \DateTimeImmutable($start, new \DateTimeZone('UTC')))
                    ->setEnd(new \DateTimeImmutable($end, new \DateTimeZone('UTC')));
                $event->addOccurrence($occurrence);
                $em->persist($occurrence);
            }
        }
        $em->flush();
    }

    /**
     * @param list<string> $expectedTitles
     */
    #[DataProvider('sortProvider')]
    public function testSortByOccurrence(string $property, string $order, array $expectedTitles): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class).'?'.http_build_query(['sort' => [$property => $order]]));

        $this->assertResponseIsSuccessful();
        $this->assertSame(array_map(fn (string $title): int => $this->ids[$title], $expectedTitles), $this->rowIds());
    }

    /**
     * @return iterable<array{string, string, list<string>}>
     */
    public static function sortProvider(): iterable
    {
        yield 'first occurrence ascending' => ['firstOccurrenceStart', 'ASC', ['Org A Event 1', 'Org B Event 1', 'Org A Event 2']];
        yield 'first occurrence descending' => ['firstOccurrenceStart', 'DESC', ['Org A Event 2', 'Org B Event 1', 'Org A Event 1']];
        yield 'last occurrence ascending' => ['lastOccurrenceEnd', 'ASC', ['Org A Event 2', 'Org A Event 1', 'Org B Event 1']];
        yield 'last occurrence descending' => ['lastOccurrenceEnd', 'DESC', ['Org B Event 1', 'Org A Event 1', 'Org A Event 2']];
    }

    /**
     * Verifies that an event without occurrences is last in both sort orders.
     */
    #[DataProvider('orderProvider')]
    public function testEventWithoutOccurrencesIsLast(string $order): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $event = $em->find(Event::class, $this->ids['Org A Event 2']);
        $this->assertInstanceOf(Event::class, $event);
        foreach ($event->getOccurrences() as $occurrence) {
            $em->remove($occurrence);
        }
        $em->flush();

        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class).'?'.http_build_query(['sort' => ['firstOccurrenceStart' => $order]]));

        $this->assertResponseIsSuccessful();
        $rowIds = $this->rowIds();
        $this->assertSame($this->ids['Org A Event 2'], end($rowIds));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function orderProvider(): iterable
    {
        yield 'ascending' => ['ASC'];
        yield 'descending' => ['DESC'];
    }

    /**
     * Verifies that the dates show in the display time zone (Europe/Copenhagen).
     */
    public function testDatesShowInDisplayTimezone(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class));

        $this->assertResponseIsSuccessful();
        $row = $crawler->filter(sprintf('tr[data-id="%d"]', $this->ids['Org A Event 2']));
        $this->assertStringContainsString('16-01-2027 00:30', $row->text());
    }

    /**
     * Verifies that the 'my events' list has the columns and the sort.
     */
    public function testMyEventsHasColumnsAndSort(): void
    {
        $this->loginAs(TestUserFixtures::ORG_EDITOR_A_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(MyEventCrudController::class).'?'.http_build_query(['sort' => ['firstOccurrenceStart' => 'DESC']]));

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('th[data-column="firstOccurrenceStart"]'));
        $this->assertCount(1, $crawler->filter('th[data-column="lastOccurrenceEnd"]'));
        $this->assertSame([$this->ids['Org A Event 2'], $this->ids['Org A Event 1']], $this->rowIds());
    }

    /**
     * Get the ids of the rows with occurrences, in the order of the list.
     *
     * @return list<int>
     */
    private function rowIds(): array
    {
        $ids = $this->client->getCrawler()->filter('tr[data-id]')->each(static fn ($row): int => (int) $row->attr('data-id'));

        return array_values(array_filter($ids, fn (int $id): bool => in_array($id, $this->ids, true)));
    }
}
