<?php

declare(strict_types=1);

namespace App\Application\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Url;

/** @extends AbstractType<array<string, mixed>> */
final class ArticleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('coverFile', FileType::class, ['mapped' => false, 'required' => false, 'constraints' => [new Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])]]);
        foreach (['title', 'summary', 'coverImage', 'coverAlt', 'seoTitle', 'seoDescription'] as $field) {
            $type = match ($field) {
                'summary', 'seoDescription' => TextareaType::class,
                'coverImage' => HiddenType::class,
                default => TextType::class,
            };
            $constraints = match ($field) {
                'coverImage' => [new Url(requireTld: false)],
                'title', 'seoTitle' => [new Length(max: 255)],
                default => [],
            };
            $builder->add($field, $type, ['error_bubbling' => false, 'label' => $field, 'required' => false, 'constraints' => $constraints]);
        }
        foreach (['blocks' => ArticleBlockType::class, 'sources' => ArticleSourceType::class] as $field => $type) {
            $builder->add($field, CollectionType::class, ['entry_type' => $type, 'allow_add' => true, 'allow_delete' => true, 'entry_options' => ['label' => false]]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'article']);
    }
}
