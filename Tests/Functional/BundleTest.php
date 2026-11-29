<?php

/*
 * This file is part of the NzoHoneypotBundle package.
 *
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Nzo\HoneypotBundle\Tests\Functional;

use Nzo\HoneypotBundle\Form\Type\HoneypotType;
use Nzo\HoneypotBundle\Tests\Functional\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

class BundleTest extends TestCase
{
    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new TestKernel(sys_get_temp_dir() . '/nzo_honeypot_' . bin2hex(random_bytes(8)));
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        (new Filesystem())->remove($this->kernel->getCacheDir());
    }

    public function testTheFormFactoryUsesTheRegisteredTypeService(): void
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        $this->assertSame(
            $container->get(HoneypotType::class),
            $this->createContactForm()->get('company_website')->getConfig()->getType()->getInnerType(),
        );
    }

    public function testABlankTrapDoesNotInterfereWithARealRequest(): void
    {
        $form = $this->createContactForm();
        $form->handleRequest(Request::create('/contact', 'POST', ['contact' => [
            'email' => 'ada@example.com',
            'message' => 'I have a question about my order.',
            'company_website' => '',
        ]]));

        $this->assertTrue($form->isSubmitted());
        $this->assertTrue($form->isValid());
        $this->assertSame(['email' => 'ada@example.com', 'message' => 'I have a question about my order.'], $form->getData());
    }

    public function testARejectedSubmissionShowsAGenericFormErrorAndCanBeRetried(): void
    {
        $form = $this->createContactForm(['honeypot_message' => 'We could not send your message. Please try again.']);
        $form->handleRequest(Request::create('/contact', 'POST', ['contact' => [
            'email' => 'ada@example.com',
            'message' => 'I have a question about my order.',
            'company_website' => 'submitted.example.com',
        ]]));

        $this->assertTrue($form->isSubmitted());
        $this->assertFalse($form->isValid());

        $twig = $this->kernel->getContainer()->get(Environment::class);
        $template = $twig->createTemplate(<<<'TWIG'
            {{ form_start(form) }}
            {{ form_errors(form) }}
            {{ form_row(form.email) }}
            {{ form_row(form.message) }}
            {{ form_widget(form.company_website) }}
            <button type="submit">Send message</button>
            {{ form_end(form) }}
            TWIG);
        $html = $template->render(['form' => $form->createView()]);

        $document = new \DOMDocument();
        $document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $input = '//input[@name="contact[company_website]"]';

        $this->assertSame(1.0, $xpath->evaluate('count(' . $input . ')'));
        $this->assertSame('text', $xpath->evaluate('string(' . $input . '/@type)'));
        $this->assertSame('off', $xpath->evaluate('string(' . $input . '/@autocomplete)'));
        $this->assertSame('-1', $xpath->evaluate('string(' . $input . '/@tabindex)'));
        $this->assertSame('true', $xpath->evaluate('string(' . $input . '/@aria-hidden)'));
        $this->assertTrue($xpath->evaluate('boolean(' . $input . '[@inert and not(@disabled)])'));
        $this->assertSame('', $xpath->evaluate('string(' . $input . '/@value)'));
        $this->assertStringNotContainsString('submitted.example.com', $html);
        $this->assertStringContainsString('We could not send your message. Please try again.', $html);
    }

    private function createContactForm(array $fieldOptions = []): FormInterface
    {
        $factory = $this->kernel->getContainer()->get(FormFactoryInterface::class);

        return $factory->createNamedBuilder('contact', FormType::class)
            ->add('email', EmailType::class)
            ->add('message', TextareaType::class)
            ->add('company_website', HoneypotType::class, $fieldOptions)
            ->getForm();
    }
}
