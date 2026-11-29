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
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class BundleTest extends TestCase
{
    private const REJECTION_MESSAGE = 'We could not send your message. Please try again.';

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
        $form = $this->createContactForm(['honeypot_message' => self::REJECTION_MESSAGE]);
        $form->handleRequest(Request::create('/contact', 'POST', ['contact' => [
            'email' => 'ada@example.com',
            'message' => 'I have a question about my order.',
            'company_website' => 'submitted.example.com',
        ]]));

        $this->assertTrue($form->isSubmitted());
        $this->assertFalse($form->isValid());

        $html = $this->renderContactForm($form);
        $xpath = $this->createXPath($html);
        $input = '//input[@name="contact[company_website]"]';

        $this->assertSame(1.0, $xpath->evaluate('count(' . $input . ')'));
        $this->assertSame('text', $xpath->evaluate('string(' . $input . '/@type)'));
        $this->assertSame('off', $xpath->evaluate('string(' . $input . '/@autocomplete)'));
        $this->assertSame('-1', $xpath->evaluate('string(' . $input . '/@tabindex)'));
        $this->assertSame('true', $xpath->evaluate('string(' . $input . '/@aria-hidden)'));
        $this->assertTrue($xpath->evaluate('boolean(' . $input . '[@inert and not(@disabled)])'));
        $this->assertSame('', $xpath->evaluate('string(' . $input . '/@value)'));
        $this->assertStringNotContainsString('submitted.example.com', $html);
        $this->assertStringContainsString(self::REJECTION_MESSAGE, $html);
    }

    public function testARejectedSubmissionCanBeRetriedWithTheRenderedCsrfToken(): void
    {
        $initial = $this->requestContactForm();
        $this->assertSame(200, $initial->getStatusCode());
        $cookies = [];
        foreach ($initial->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
        $this->assertArrayHasKey('MOCKSESSID', $cookies);

        $tokenInput = 'string(//input[@type="hidden" and @name="contact[_token]"]/@value)';
        $token = $this->createXPath($initial->getContent())->evaluate($tokenInput);
        $this->assertNotSame('', $token);

        $submission = ['email' => 'ada@example.com', 'message' => 'I have a question about my order.'];
        $missingToken = $this->requestContactForm($submission + ['company_website' => ''], $cookies);
        $this->assertSame(422, $missingToken->getStatusCode());
        $this->assertStringContainsString('The CSRF token is invalid.', $missingToken->getContent());

        $rejected = $this->requestContactForm($submission + [
            '_token' => $token,
            'company_website' => 'submitted.example.com',
        ], $cookies);
        $this->assertSame(422, $rejected->getStatusCode());
        $this->assertStringContainsString(self::REJECTION_MESSAGE, $rejected->getContent());
        $this->assertStringNotContainsString('The CSRF token is invalid.', $rejected->getContent());

        $retryView = $this->createXPath($rejected->getContent());
        $retryToken = $retryView->evaluate($tokenInput);
        $this->assertNotSame('', $retryToken);
        $this->assertSame('', $retryView->evaluate('string(//input[@name="contact[company_website]"]/@value)'));

        $accepted = $this->requestContactForm($submission + ['_token' => $retryToken, 'company_website' => ''], $cookies);
        $this->assertSame(200, $accepted->getStatusCode());
        $this->assertSame('Message sent.', $accepted->getContent());
    }

    private function requestContactForm(?array $submission = null, array $cookies = []): Response
    {
        $request = Request::create(
            '/contact',
            null === $submission ? 'GET' : 'POST',
            null === $submission ? [] : ['contact' => $submission],
            $cookies,
        );
        $request->attributes->set('_controller', function (Request $request): Response {
            $form = $this->createContactForm(['honeypot_message' => self::REJECTION_MESSAGE], csrfProtection: true);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                return new Response('Message sent.');
            }

            return new Response($this->renderContactForm($form), $form->isSubmitted() ? 422 : 200);
        });

        return $this->kernel->handle($request, catch: false);
    }

    private function renderContactForm(FormInterface $form): string
    {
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

        return $template->render(['form' => $form->createView()]);
    }

    private function createXPath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $document->loadHTML($html);

        return new \DOMXPath($document);
    }

    private function createContactForm(array $fieldOptions = [], bool $csrfProtection = false): FormInterface
    {
        $factory = $this->kernel->getContainer()->get(FormFactoryInterface::class);

        return $factory->createNamedBuilder('contact', FormType::class, null, ['csrf_protection' => $csrfProtection])
            ->add('email', EmailType::class)
            ->add('message', TextareaType::class)
            ->add('company_website', HoneypotType::class, $fieldOptions)
            ->getForm();
    }
}
