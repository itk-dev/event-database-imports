<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\DataFixtures\OrganizationFixtures;
use App\Entity\Event;
use App\Entity\Organization;
use App\Entity\Tag;
use App\Entity\Vocabulary;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * A vocabulary with two tags, one tag outside the vocabulary and one event with a tag inside and a tag outside.
 */
final class TestTagFixtures extends Fixture implements DependentFixtureInterface
{
    public const string VOCABULARY = 'aarhusguiden';
    public const string TAG_IN_A = 'Koncert';
    public const string TAG_IN_B = 'Teater';
    public const string TAG_OUT = 'Fritekst';
    public const string EVENT_TITLE = 'Tagged event';

    public function load(ObjectManager $manager): void
    {
        $vocabulary = new Vocabulary();
        $vocabulary->setName(self::VOCABULARY)
            ->setDescription('Test vocabulary');

        $tagInA = $this->createTag($manager, self::TAG_IN_A);
        $tagInB = $this->createTag($manager, self::TAG_IN_B);
        $tagOut = $this->createTag($manager, self::TAG_OUT);
        $vocabulary->addTag($tagInA)->addTag($tagInB);
        $manager->persist($vocabulary);

        $event = new Event();
        $event->setTitle(self::EVENT_TITLE)
            ->setDescription('Lorem ipsum dolor sit amet.')
            ->setExcerpt('Lorem ipsum')
            ->setUrl('https://example.com/tagged')
            ->setPublicAccess(true)
            ->setUpdatedBy('test')
            ->setEditable(true)
            ->setOrganization($this->getReference(OrganizationFixtures::AAKB, Organization::class))
            ->addTag($tagInA)
            ->addTag($tagOut);
        $manager->persist($event);

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            OrganizationFixtures::class,
        ];
    }

    private function createTag(ObjectManager $manager, string $name): Tag
    {
        $tag = new Tag();
        $tag->setName($name);
        $manager->persist($tag);

        return $tag;
    }
}
