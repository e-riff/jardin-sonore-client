<?php

declare(strict_types=1);

namespace App\Application\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Url;

/** @extends AbstractType<array<string, mixed>> */
final class ArticleSourceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('label', TextType::class, ['label' => 'source_label', 'constraints' => [new NotBlank()]])
            ->add('url', UrlType::class, ['label' => 'source_url', 'required' => false, 'empty_data' => '', 'constraints' => [new Url()]]);
    }
}
