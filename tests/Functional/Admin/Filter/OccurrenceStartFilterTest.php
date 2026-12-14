<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin\Filter;

use App\Controller\Admin\EventCrudController;
use App\Controller\Admin\MyEventCrudController;
use App\DataFixtures\OrganizationFixtures;
use App\Entity\Address;
use App\Entity\Event;
use App\Entity\Location;
use App\Entity\Occurrence;
use App\Tests\Fixtures\TestEventFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * Occurrences (UTC) used in all tests:
 *  - Org A Event 1: 2026-07-01 10:00 and 2026-07-02 10:00 (two in the period).
 *  - Org A Event 2: 2026-08-01 10:00 (after the period).
 *  - Org B Event 1: 2026-06-30 22:30, which is 2026-07-01 00:30 in Europe/Copenhagen.
 *  - Orphan Event: no occurrences.
 */
final class OccurrenceStartFilterTest extends AbstractAdminTestCase
{
    private const array JULY_PERIOD = [
        'filters[occurrences][comparison]' => 'between',
        'filters[occurrences][value]' => '2026-07-01T00:00',
        'filters[occurrences][value2]' => '2026-07-03T00:00',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
            TestEventFixtures::class,
        ]);

        $this->addOccurrence('Org A Event 1', '2026-07-01 10:00');
        $this->addOccurrence('Org A Event 1', '2026-07-02 10:00');
        $this->addOccurrence('Org A Event 2', '2026-08-01 10:00');
        $this->addOccurrence('Org B Event 1', '2026-06-30 22:30');
        $this->entityManager()->flush();
    }

    /**
     * Verifies 'between' shows only events with an occurrence that starts in the period.
     */
    public function testBetweenShowsEventsWithOccurrenceInPeriod(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, 'index', self::JULY_PERIOD));

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Org A Event 1', 'Org B Event 1'], $this->rowTitles($crawler));
    }

    /**
     * Verifies the period limits are Europe/Copenhagen times: 2026-06-30 22:30 UTC is 2026-07-01 00:30 local time.
     *
     * The PHP default time zone is set to UTC, so the result does not depend on php.ini.
     */
    public function testPeriodLimitsAreCopenhagenTime(): void
    {
        $defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');

        try {
            $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
            $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, 'index', [
                'filters[occurrences][comparison]' => 'between',
                'filters[occurrences][value]' => '2026-06-30T00:00',
                'filters[occurrences][value2]' => '2026-06-30T23:59',
            ]));
        } finally {
            date_default_timezone_set($defaultTimezone);
        }

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->rowTitles($crawler));
    }

    /**
     * Verifies an event with two occurrences in the period shows one time.
     */
    public function testEventWithTwoOccurrencesShowsOneTime(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, 'index', [
            'filters[occurrences][comparison]' => 'between',
            'filters[occurrences][value]' => '2026-07-01T06:00',
            'filters[occurrences][value2]' => '2026-07-03T00:00',
        ]));

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Org A Event 1'], $this->rowTitles($crawler));
    }

    /**
     * Verifies the filter works together with the location filter.
     */
    public function testCombinesWithLocationFilter(): void
    {
        $location = $this->createLocation('Filter location');
        $this->findEvent('Org A Event 1')->setLocation($location);
        $this->findEvent('Org A Event 2')->setLocation($location);
        $this->entityManager()->flush();

        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, 'index', self::JULY_PERIOD + [
            'filters[location][comparison]' => '=',
            'filters[location][value]' => (string) $location->getId(),
        ]));

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Org A Event 1'], $this->rowTitles($crawler));
    }

    /**
     * Verifies the filter works in the 'my events' list.
     */
    public function testWorksInMyEventsList(): void
    {
        $this->loginAs(TestUserFixtures::ORG_EDITOR_A_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(MyEventCrudController::class, 'index', self::JULY_PERIOD));

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Org A Event 1'], $this->rowTitles($crawler));
    }

    /**
     * @return list<string> sorted titles of the events in the list
     */
    private function rowTitles(Crawler $crawler): array
    {
        $titles = $crawler->filter('table.datagrid tbody tr[data-id] td[data-column="title"]')
            ->each(static fn (Crawler $cell): string => trim($cell->text()));
        sort($titles);

        return $titles;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function findEvent(string $title): Event
    {
        $event = $this->entityManager()->getRepository(Event::class)->findOneBy(['title' => $title]);
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }

    private function addOccurrence(string $eventTitle, string $utcStart): void
    {
        $start = new \DateTimeImmutable($utcStart, new \DateTimeZone('UTC'));
        $event = $this->findEvent($eventTitle);

        $occurrence = new Occurrence();
        $occurrence->setStart($start)
            ->setEnd($start->modify('+1 hour'))
            ->setEvent($event);
        $event->addOccurrence($occurrence);

        $this->entityManager()->persist($occurrence);
    }

    private function createLocation(string $name): Location
    {
        $address = new Address();
        $address->setStreet($name.' Street 1')
            ->setCity('Aarhus')
            ->setCountry('DK')
            ->setPostalCode('8000')
            ->setRegion('Midtjylland')
            ->setEditable(true);
        $this->entityManager()->persist($address);

        $location = new Location();
        $location->setName($name)
            ->setAddress($address);
        $this->entityManager()->persist($location);

        return $location;
    }
}
