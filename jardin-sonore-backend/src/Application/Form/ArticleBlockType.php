<?php

declare(strict_types=1);

namespace App\Application\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Url;

/** @extends AbstractType<array<string, mixed>> */
final class ArticleBlockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $kinds = ['text', 'heading', 'image', 'split', 'quote', 'list'];
        $builder->add('kind', ChoiceType::class, ['choices' => array_combine(array_map(static fn (string $kind): string => "kind.{$kind}", $kinds), $kinds), 'label' => 'kind.label'])
            ->add('text', TextareaType::class, ['required' => false, 'label' => 'text', 'attr' => ['rows' => 6]])
            ->add('image', HiddenType::class, ['error_bubbling' => false, 'required' => false, 'label' => 'image', 'constraints' => [new Url(requireTld: false)]])
            ->add('alt', TextType::class, ['required' => false, 'label' => 'alt'])
            ->add('attribution', TextType::class, ['required' => false, 'label' => 'attribution']);
    }
}
