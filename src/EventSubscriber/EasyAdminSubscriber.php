<?php

namespace App\EventSubscriber;

use App\Entity\Address;
use App\Entity\Event;
use App\Entity\Feed;
use App\Entity\Image;
use App\Entity\Location;
use App\Entity\Tag;
use App\Entity\Vocabulary;
use App\Message\ImageMessage;
use App\Repository\ImageRepository;
use App\Service\ContentNormalizerInterface;
use App\Service\EventFinder;
use App\Utils\UriHelper;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityUpdatedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\MessageBusInterface;

class EasyAdminSubscriber
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
        private readonly EventFinder $eventFinder,
        private readonly ContentNormalizerInterface $contentNormalizer,
        private readonly UriHelper $uriHelper,
        private readonly ImageRepository $imageRepository,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
    ) {
    }

    #[AsEventListener(event: BeforeEntityUpdatedEvent::class)]
    public function beforeEntityUpdatedEvent(BeforeEntityUpdatedEvent $event): void
    {
        $entity = $event->getEntityInstance();

        $this->handleNormalization($entity);
    }

    #[AsEventListener(event: BeforeEntityPersistedEvent::class)]
    public function beforeEntityPersisted(BeforeEntityPersistedEvent $event): void
    {
        $entity = $event->getEntityInstance();

        if ($entity instanceof Event) {
            $this->copySharedImageFile($entity->getImage());
        }

        $this->handleNormalization($entity);
    }

    #[AsEventListener(event: AfterEntityUpdatedEvent::class)]
    public function afterEntityUpdated(AfterEntityUpdatedEvent $event): void
    {
        $entity = $event->getEntityInstance();
        $this->handleEntity($entity);
    }

    #[AsEventListener(event: AfterEntityPersistedEvent::class)]
    public function afterEntityPersisted(AfterEntityPersistedEvent $event): void
    {
        $entity = $event->getEntityInstance();
        $this->handleEntity($entity);
    }

    /**
     * Handle normalization of content.
     *
     * @param object $entity
     *   The entity to preform normalization on
     */
    private function handleNormalization(object $entity): void
    {
        if ($entity instanceof Event) {
            $description = $entity->getDescription();
            if (!is_null($description)) {
                $entity->setDescription($this->contentNormalizer->sanitize($description));
            }

            $excerpt = $entity->getExcerpt();
            if (!in_array($excerpt, [null, '', '0'], true)) {
                $excerpt = $this->contentNormalizer->trimLength($excerpt, Event::EXCERPT_MAX_LENGTH);
                $entity->setExcerpt($excerpt);
            } elseif (!is_null($description)) {
                $entity->setExcerpt($description);
            }

            $image = $entity->getImage();
            if ($image instanceof Image && !$entity->getFeed() instanceof Feed && in_array($image->getLocal(), [null, ''], true)) {
                // The image file was deleted in the admin (or none was uploaded). Detach the image, so the image
                // import does not restore it from its source, which points at the deleted file.
                $entity->setImage(null);
            } else {
                $this->setImageSource($image);
            }
        }

        if ($entity instanceof Image) {
            $this->setImageSource($entity);
        }

        if ($entity instanceof Feed) {
            $entity->setConfigurationValue();
        }

        if ($entity instanceof Tag) {
            $entity->setSlug();
        }

        if ($entity instanceof Vocabulary) {
            $entity->setSlug();
        }
    }

    /**
     * Give a new image its own file when a different image row uses the same file (a copied event).
     *
     * Two image rows must not share a file, because the admin deletes the old file when an image is replaced.
     */
    private function copySharedImageFile(?Image $image): void
    {
        $local = $image?->getLocal();
        if (null === $local || '' === $local || null !== $image->getId() || 0 === $this->imageRepository->count(['local' => $local])) {
            return;
        }

        $imageDir = $this->projectDir.'/'.UriHelper::IMAGE_DIR.'/';
        $newLocal = sprintf('%s/%s-%s.%s', UriHelper::UPLOAD_FOLDER, pathinfo($local, PATHINFO_FILENAME), bin2hex(random_bytes(4)), pathinfo($local, PATHINFO_EXTENSION));
        new Filesystem()->copy($imageDir.$local, $imageDir.$newLocal);
        $image->setLocal($newLocal);
    }

    private function setImageSource(?Image $image): void
    {
        if ($image instanceof Image) {
            $local = $image->getLocal();

            if (null !== $local && '' !== $local) {
                $url = $this->uriHelper->getAbsoluteLocalFileUrl($local);

                $image->setSource($url);
            }
        }
    }

    /**
     * Handling the entity and sends it to reindexing.
     *
     * @TODO: change into message to not lock up UI.
     *
     * @throws \App\Exception\NotSupportedEntityException
     */
    private function handleEntity(object $entity): void
    {
        switch ($entity::class) {
            case Image::class:
            case Tag::class:
            case Address::class:
            case Location::class:
                $events = $this->eventFinder->findEvents($entity);
                foreach ($events as $event) {
                    $this->index($event);
                }
                break;

            case Event::class:
                $this->index($entity);
                break;
        }
    }

    /**
     * Re-index event by injection it into the queue system.
     *
     * @param Event $event
     *   The event to reindex
     */
    private function index(Event $event): void
    {
        $eventId = $event->getId();
        if (!is_null($eventId)) {
            $this->messageBus->dispatch(new ImageMessage($eventId, $event->getImage()?->getId()));
        } else {
            // This should be impossible.
            $this->logger->error('Tried to reindex event without an ID');
        }
    }
}
