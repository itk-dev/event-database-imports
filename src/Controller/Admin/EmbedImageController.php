<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Image;
use App\Repository\ImageRepository;
use App\Utils\UriHelper;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Image as ImageConstraint;

class EmbedImageController extends AbstractBaseCrudController
{
    /**
     * @param list<non-empty-string> $allowedMimeTypes
     */
    public function __construct(
        #[Autowire('%env(json:ALLOWED_IMAGE_MIME_TYPES)%')]
        private readonly array $allowedMimeTypes,
        private readonly ImageRepository $imageRepository,
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir,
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
                // EasyAdmin deletes the old file when an image is replaced or deleted. Keep the file when a different
                // image row uses it: on the new event page, the file belongs to the event that is copied.
                // Use the page of the request: the embedded form uses the "edit" page for a copied image.
                ->setFormTypeOption('upload_delete', function (File $file): void {
                    $local = Path::makeRelative($file->getPathname(), $this->projectDir.'/'.UriHelper::IMAGE_DIR);
                    $isNewPage = Crud::PAGE_NEW === $this->getContext()?->getCrud()?->getCurrentPage();
                    if ($this->imageRepository->count(['local' => $local]) > ($isNewPage ? 0 : 1)) {
                        return;
                    }

                    unlink($file->getPathname());
                }),
        ];
    }
}
