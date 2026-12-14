<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Image;
use App\Utils\UriHelper;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Image as ImageConstraint;
use Symfony\Component\Validator\Constraints\NotBlank;

class EmbedImageController extends AbstractBaseCrudController
{
    /**
     * @param list<non-empty-string> $allowedMimeTypes
     */
    public function __construct(
        #[Autowire('%env(json:ALLOWED_IMAGE_MIME_TYPES)%')]
        private readonly array $allowedMimeTypes,
    ) {
    }

    #[\Override]
    public static function getEntityFqcn(): string
    {
        return Image::class;
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('title')
                ->setLabel(new TranslatableMessage('admin.image.title')),
            ImageField::new('local')
                ->setLabel(new TranslatableMessage('admin.image.local'))
                // Store "uploads/<file>", relative to the image root like fetched feed images ("<folder>/<file>").
                ->setUploadDir(UriHelper::IMAGE_DIR)
                ->setUploadedFileNamePattern(UriHelper::UPLOAD_FOLDER.'/[slug]-[randomhash].[extension]')
                // Same types as feed images, and reject files the image library cannot decode.
                ->setFileConstraints(new ImageConstraint(mimeTypes: $this->allowedMimeTypes, detectCorrupted: true))
                // Only offer the allowed types in the file picker. Not via mimeTypes(), which adds a second constraint.
                ->setCustomOption(ImageField::OPTION_MIME_TYPES, null)
                ->setFormTypeOption('attr.accept', implode(',', $this->allowedMimeTypes))
                // The image is required: the editor can replace the image, but cannot remove it.
                ->isDeletable(false)
                // EasyAdmin gives the "new" page name when the event has no image. A required file input on an
                // event that has an image stops the browser submit.
                ->setRequired(Crud::PAGE_NEW === $pageName)
                // Server rule for the admin form only. Not an entity constraint: feed events without an image must
                // continue to import.
                ->setFormTypeOption('constraints', [new NotBlank(message: 'entity.image.local.not_blank')]),
        ];
    }
}
