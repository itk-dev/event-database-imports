<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/** @extends AbstractType<mixed> */
class ChangePasswordFormType extends AbstractType
{
    // Same password rules as RegistrationFormType.
    private const int MIN_LENGTH = 8;
    private const int MAX_LENGTH = 4096;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'options' => [
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'first_options' => [
                'label' => new TranslatableMessage('reset_password.form.new_password'),
                'constraints' => [
                    new NotBlank(message: 'reset_password.form.enter_password'),
                    new Length(
                        min: self::MIN_LENGTH,
                        // max length allowed by Symfony for security reasons
                        max: self::MAX_LENGTH,
                        minMessage: 'Your password should be at least {{ limit }} characters',
                    ),
                ],
            ],
            'second_options' => [
                'label' => new TranslatableMessage('reset_password.form.repeat_password'),
            ],
            'invalid_message' => 'reset_password.form.passwords_must_match',
            'mapped' => false,
        ]);
    }
}
