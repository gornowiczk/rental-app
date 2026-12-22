<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Imię',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Podaj imię'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nazwisko',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Podaj nazwisko'],
            ])
            ->add('address', TextType::class, [
                'label' => 'Adres',
                'required' => false,
                'attr' => ['class' => 'form-control', 'placeholder' => 'Podaj adres'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adres e-mail',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Podaj adres e-mail'],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options'  => [
                    'label' => 'Hasło',
                    'attr' => ['class' => 'form-control', 'placeholder' => 'Podaj hasło'],
                ],
                'second_options' => [
                    'label' => 'Powtórz hasło',
                    'attr' => ['class' => 'form-control', 'placeholder' => 'Powtórz hasło'],
                ],
                'invalid_message' => 'Hasła muszą być identyczne.',
                'mapped' => false,
                'constraints' => [
                    new Assert\NotBlank(message: 'Podaj hasło.'),
                    new Assert\Length(
                        min: 12,
                        max: 4096,
                        minMessage: 'Hasło powinno mieć co najmniej {{ limit }} znaków.'
                    ),
                ],
            ])
            ->add('acceptTerms', CheckboxType::class, [
                'label' => 'Akceptuję regulamin',
                'mapped' => false,
                'constraints' => [
                    new Assert\IsTrue(message: 'Zaakceptuj regulamin, aby utworzyć konto.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
