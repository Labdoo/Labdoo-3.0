<?php

declare(strict_types=1);

namespace Labdoo\Tests\Unit;

use CommerceGuys\Addressing\Country\CountryRepository;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Serialization\PhpSerialize;
use Drupal\Component\Utility\EmailValidator;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\Query\Upsert;
use Drupal\Core\Database\Statement\StatementBase;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\KeyValueStore\MemoryStorage;
use Drupal\Core\Language\Language;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Locale\CountryManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Theme\Registry;
use Drupal\labdoo_notifications\Controller\NotificationController;
use Drupal\labdoo_notifications\Form\ContactRoutingForm;
use Drupal\labdoo_notifications\Service\ContactRouting;
use Drupal\labdoo_notifications\Service\ContactRoutingStore;
use Drupal\labdoo_notifications\Service\EmailProcessor;
use Drupal\Tests\UnitTestCase;
use Drupal\webform\WebformSubmissionInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Yaml\Yaml;

/**
 * Exercises the contact Webform hooks without a database or mail transport.
 */
#[Group('labdoo_notifications')]
final class ContactRoutingTest extends UnitTestCase {

  private const MODULE = __DIR__ . '/../../web/modules/custom/labdoo_notifications/';
  private const SYNC = __DIR__ . '/../../config/sync/';
  private const GENERAL = 'contact@labdoo.org';
  private const POOL = [
    'jordi.hernandez@labdoo.org',
    'eulalia.picas@labdoo.org',
    'maite.fortino@labdoo.org',
  ];

  /**
   * The simulated persistent routing collection.
   */
  private MemoryStorage $state;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once self::MODULE . 'labdoo_notifications.module';
    $this->state = new MemoryStorage(ContactRouting::CONFIG);
  }

  /**
   * Checks the shipped permissions, form and Webform settings together.
   */
  public function testConfiguration(): void {
    $file = ContactRouting::CONFIG . '.yml';
    $settings = Yaml::parseFile(self::SYNC . $file);
    $this->assertSame($settings, Yaml::parseFile(self::MODULE . 'config/install/' . $file));
    $this->assertSame(self::POOL, $settings['volunteers']);
    $this->assertTrue($settings['rotation_enabled']);
    $this->assertSame([self::GENERAL], $settings['general']);
    $this->assertTrue($settings['laptop_enabled']);
    $this->assertSame('4', $settings['laptop_reason']);
    $this->assertSame('fallback', $settings['laptop_scope']);
    $this->assertCount(5, $settings['countries']);
    $this->assertCount(12, $settings['cities']);
    $role = Yaml::parseFile(self::SYNC . 'user.role.superhub_manager.yml');
    $this->assertSame('superhub_manager', $role['id']);
    $this->assertContains('labdoo_notifications', $role['dependencies']['module']);
    $permission = 'administer labdoo contact routing';
    $this->assertContains($permission, $role['permissions']);
    $this->assertTrue(Yaml::parseFile(self::SYNC . 'user.role.administrator.yml')['is_admin']);
    foreach (['anonymous', 'authenticated'] as $roleId) {
      $this->assertNotContains($permission, Yaml::parseFile(self::SYNC . "user.role.$roleId.yml")['permissions']);
    }
    $this->assertArrayHasKey($permission, Yaml::parseFile(self::MODULE . 'labdoo_notifications.permissions.yml'));
    $route = Yaml::parseFile(self::MODULE . 'labdoo_notifications.routing.yml')[ContactRouting::CONFIG];
    $this->assertSame($permission, $route['requirements']['_permission']);
    $this->assertSame('/admin/config/labdoo/contact-routing', $route['path']);
    $this->assertSame(ContactRouting::CONFIG, Yaml::parseFile(self::MODULE . 'labdoo_notifications.links.menu.yml')[ContactRouting::CONFIG]['route_name']);
    $webform = Yaml::parseFile(self::SYNC . 'webform.webform.contact_labdoo.yml');
    $elements = Yaml::parse($webform['elements']);
    $reasons = $elements['flexbox']['contact_form']['the_reason_you_are_contacting_labdoo_org']['#options'];
    $this->assertStringContainsString('solicit laptops', $reasons[$settings['laptop_reason']]);
    $handlers = $webform['handlers'];
    foreach (['admin_notification', 'autoreply'] as $id) {
      $this->assertTrue($handlers[$id]['status']);
      $this->assertSame(['completed'], $handlers[$id]['settings']['states']);
    }
    $this->assertSame('[labdoo_notifications:contact_shub_subject]', $handlers['admin_notification']['settings']['subject']);
    $this->assertSame('[labdoo_notifications:contact_shub_body]', $handlers['admin_notification']['settings']['body']);
    $this->assertSame('[labdoo_notifications:contact_shub_to_mail]', $handlers['admin_notification']['settings']['to_mail']);
    $this->assertSame('[webform_submission:values:email_address]', $handlers['autoreply']['settings']['to_mail']);
    $this->assertLessThan($handlers['admin_notification']['weight'], $handlers['autoreply']['weight']);
  }

  /**
   * Runs the real routing and template code with in-memory dependencies.
   */
  private function services(array $overrides = [], string $langcode = 'es'): ContainerBuilder {
    $settings = Yaml::parseFile(self::SYNC . ContactRouting::CONFIG . '.yml');
    $factory = $this->getConfigFactoryStub([
      ContactRouting::CONFIG => $overrides + $settings,
      'system.site' => ['mail' => 'site@example.org'],
    ]);
    $store = $this->createMock(ContactRoutingStore::class);
    $store->method('get')->willReturnCallback($this->state->get(...));
    $store->method('setMultiple')->willReturnCallback($this->state->setMultiple(...));
    $store->method('delete')->willReturnCallback($this->state->delete(...));
    $store->method('lockAndRead')->willReturnCallback(fn(string $key) => $this->state->getMultiple(['counter', $key]));
    $languages = $this->createMock(LanguageManagerInterface::class);
    $languages->method('getCurrentLanguage')->willReturn(new Language(['id' => $langcode]));
    $languages->method('getLanguages')->willReturn(['fr' => new Language(['id' => 'fr'])]);
    $countries = $this->createMock(CountryManagerInterface::class);
    $repository = new CountryRepository();
    $countries->method('getList')->willReturn($repository->getList('en') + ['ZZ' => 'Custom country']);
    $validator = new EmailValidator();
    $routing = new ContactRouting($factory, $store, $countries, $repository, $languages, $validator);
    $files = $this->createMock(FileSystemInterface::class);
    $files->method('realpath')->willReturnCallback('realpath');
    $module = $this->createMock(Extension::class);
    $module->method('getPath')->willReturn(rtrim(self::MODULE, '/'));
    $modules = $this->createMock(ModuleHandlerInterface::class);
    $modules->method('getModule')->willReturn($module);
    $logs = $this->createMock(LoggerChannelFactoryInterface::class);
    $logs->method('get')->willReturn($this->createMock(LoggerChannelInterface::class));
    $requests = new RequestStack();
    $requests->push(Request::create('https://example.org/es/content/contact-labdoo'));
    $processor = new EmailProcessor($this->createMock(AccountInterface::class), $languages, $files, $logs, $this->createMock(MailManagerInterface::class), $factory, $modules, $requests);
    $processor->setStringTranslation($this->getStringTranslationStub());
    $container = new ContainerBuilder();
    $container->set('config.factory', $factory);
    $container->set(ConfigFactoryInterface::class, $factory);
    $container->set(TypedConfigManagerInterface::class, $this->createMock(TypedConfigManagerInterface::class));
    $container->set('email.validator', $validator);
    $container->set('request_stack', $requests);
    $container->set('language_manager', $languages);
    $container->set('labdoo_notifications.contact_routing', $routing);
    $container->set('labdoo_notifications.email_processor', $processor);
    \Drupal::setContainer($container);
    return $container;
  }

  /**
   * Builds a Webform submission with a composite address.
   */
  private function submission(int $id, string $country = 'España', string $city = '', int $reason = 4, string $state = 'completed'): WebformSubmissionInterface&MockObject {
    $submission = $this->createMock(WebformSubmissionInterface::class);
    $submission->method('id')->willReturn($id);
    $submission->method('bundle')->willReturn('contact_labdoo');
    $submission->method('getState')->willReturn($state);
    $submission->method('getData')->willReturn([
      'country' => ['country' => $country, 'city' => $city],
      'email_address' => 'ana@example.org',
      'message' => 'Private submission',
      'the_reason_you_are_contacting_labdoo_org' => $reason,
    ]);
    return $submission;
  }

  /**
   * The store requires the save transaction and reads under a row lock.
   */
  public function testAssignmentLock(): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('inTransaction')->willReturn(TRUE, FALSE);
    $upsert = $this->createMock(Upsert::class);
    $upsert->method('key')->willReturnSelf();
    $upsert->expects($this->once())->method('fields')->with([
      'collection' => ContactRouting::CONFIG,
      'name' => 'mutex',
      'value' => PhpSerialize::encode(TRUE),
    ])->willReturnSelf();
    $upsert->expects($this->once())->method('execute');
    $connection->expects($this->once())->method('upsert')->with('key_value')->willReturn($upsert);
    $query = $this->createMock(SelectInterface::class);
    $query->method('fields')->willReturnSelf();
    $query->method('condition')->willReturnSelf();
    $query->expects($this->once())->method('forUpdate')->willReturnSelf();
    $statement = $this->createMock(StatementBase::class);
    $statement->method('fetchAllKeyed')->willReturn(['counter' => PhpSerialize::encode(5)]);
    $query->method('execute')->willReturn($statement);
    $connection->expects($this->once())->method('select')->with('key_value')->willReturn($query);
    $store = new ContactRoutingStore(ContactRouting::CONFIG, new PhpSerialize(), $connection);
    $this->assertSame(['counter' => 5], $store->lockAndRead('submission.1'));
    $this->expectException(\LogicException::class);
    $store->lockAndRead('submission.2');
  }

  /**
   * Repeated rendering, retries, drafts and regional matches use no turns.
   */
  public function testRotation(): void {
    $this->services();
    $to = static fn($submission) => labdoo_notifications_tokens('labdoo_notifications', [
      'contact_shub_to_mail' => '[to]',
    ], ['webform_submission' => $submission])['[to]'];
    labdoo_notifications_webform_submission_insert($this->submission(1, state: 'draft_created'));
    $first = $this->submission(1, reason: 3);
    $to($first);
    $this->assertSame([], $this->state->getAll());
    labdoo_notifications_webform_submission_update($first);
    labdoo_notifications_webform_submission_insert($this->submission(2, 'Alemania'));
    foreach ([3, 4, 5] as $index => $id) {
      $submission = $this->submission($id, reason: 3);
      labdoo_notifications_webform_submission_insert($submission);
      $this->assertSame(self::GENERAL . ',' . self::POOL[($index + 1) % 3], $to($submission));
      $this->assertSame(self::GENERAL . ',' . self::POOL[0], $to($first));
      $this->services();
      labdoo_notifications_webform_submission_update($submission);
      labdoo_notifications_webform_submission_update($first);
    }
    $this->assertSame(4, $this->state->get('counter'));
    labdoo_notifications_webform_submission_delete($first);
    $this->assertFalse($this->state->has('submission.1'));
    $this->assertSame(4, $this->state->get('counter'));
  }

  /**
   * Localized names and city overrides use the exact legacy recipients.
   */
  public function testRegions(): void {
    $router = $this->services()->get('labdoo_notifications.contact_routing');
    $this->assertSame('ES', $router->countryCode('España'));
    $this->assertSame('ZZ', $router->countryCode('Custom country'));
    foreach ([
      'DE' => 'contact-D@Labdoo.org',
      'Alemania' => 'contact-D@Labdoo.org',
      'Germany' => 'contact-D@Labdoo.org',
      'Deutschland' => 'contact-D@Labdoo.org',
      'Suisse' => 'zuerich-hub@labdoo.org',
      'Suiza' => 'zuerich-hub@labdoo.org',
      'Österreich' => 'Salzburg-Hub@Labdoo.org',
      'Taiwan' => 'wendy.lu@labdoo.org',
      'United States' => 'wendy.lu@labdoo.org,new-york-hub@labdoo.org',
      ' deu ' => 'contact-D@Labdoo.org',
    ] as $country => $targets) {
      $route = $router->delivery($this->submission(1, $country));
      $this->assertFalse($route['special']);
      $this->assertSame(self::GENERAL . ',' . $targets, $route['to']);
    }
    $this->assertSame(self::GENERAL . ',cesar.seoane@labdoo.org,andres.martin@labdoo.org', $router->delivery($this->submission(1, 'ES', ' MADRID '))['to']);
    foreach ([
      'New York', 'New York City', 'NY', 'nYc', 'Manhattan, New York',
      'Queens, New York', 'Brooklyn, New York', 'Bronx, New York',
      'Staten Island, New York', 'NJ', 'New Jersey',
    ] as $city) {
      $route = $router->delivery($this->submission(1, 'us', $city));
      $this->assertSame(self::GENERAL . ',new-york-hub@labdoo.org', $route['to']);
      $this->assertFalse($route['special']);
    }
  }

  /**
   * The second message replaces only the superhub notification.
   */
  public function testLaptopTokens(): void {
    $container = $this->services();
    $submission = $this->submission(1);
    labdoo_notifications_webform_submission_insert($submission);
    $tokens = labdoo_notifications_tokens('labdoo_notifications', [
      'contact_shub_to_mail' => '[to]',
      'contact_shub_subject' => '[subject]',
      'contact_shub_body' => '[body]',
      'contact_subject' => '[ack]',
    ], ['webform_submission' => $submission]);
    $this->assertSame(self::GENERAL . ',ana@example.org,' . self::POOL[0], $tokens['[to]']);
    $this->assertStringContainsString('se necesita más información', $tokens['[subject]']);
    $this->assertStringContainsString('Gracias por contactar al Proyecto', $tokens['[ack]']);
    $this->assertStringContainsString('toda la información a ' . self::POOL[0], $tokens['[body]']);
    $this->assertStringNotContainsString('[CONTACT_EMAIL_RESPONDER]', $tokens['[body]']);
    $this->assertStringNotContainsString('[LANGUAGE_MENU]', $tokens['[body]']);
    $this->assertStringNotContainsString('Private', $tokens['[body]']);
    $this->assertSame(1, preg_match("/href='([^']+language=zh-hant)'/", $tokens['[body]'], $matches));
    $requests = $container->get('request_stack');
    $request = Request::create(Html::decodeEntities($matches[1]));
    $requests->push($request);
    $controller = new NotificationController($requests, $container->get('language_manager'), $container->get('labdoo_notifications.email_processor'), $this->createMock(Registry::class));
    $controller->setStringTranslation($this->getStringTranslationStub());
    $preview = $controller->displayNotificationEmail();
    $this->assertStringContainsString('more info is needed', $preview['#subject']);
    $this->assertStringContainsString('all the information to ' . self::POOL[0], $preview['#body']);
    $request->query->set('CONTACT_EMAIL_RESPONDER', 'other@example.org');
    $this->assertArrayNotHasKey('#body', $controller->displayNotificationEmail());
  }

  /**
   * Resending HTML mail keeps the language and assignment from completion.
   */
  public function testHtmlResend(): void {
    $this->services();
    $submission = $this->submission(1);
    $submission->method('getLangcode')->willReturn('es');
    labdoo_notifications_webform_submission_insert($submission);
    $this->services(['volunteers' => ['new@example.org']], 'en');
    labdoo_notifications_webform_submission_update($submission);
    $tokens = labdoo_notifications_tokens('labdoo_notifications', [
      'contact_shub_subject' => '[subject]',
      'contact_shub_body' => '[body]',
    ], ['webform_submission' => $submission], ['html' => TRUE]);
    $this->assertStringContainsString('se necesita más información', $tokens['[subject]']);
    $this->assertInstanceOf(MarkupInterface::class, $tokens['[body]']);
    $body = (string) $tokens['[body]'];
    $this->assertStringContainsString('<a href=', $body);
    $this->assertStringContainsString('toda la información a ' . self::POOL[0], $body);
    $this->assertStringNotContainsString('ana@example.org', urldecode($body));
    $this->assertSame(1, $this->state->get('counter'));
  }

  /**
   * Imported names and mixed-case aliases behave like form-normalized rules.
   */
  public function testImportedRules(): void {
    $router = $this->services([
      'general' => ['first@example.org', 'second@example.org'],
      'countries' => [['match' => ' España ', 'emails' => ['FIRST@example.org', 'region@example.org']]],
      'cities' => [['match' => 'Málaga', 'emails' => ['city@example.org']]],
    ])->get('labdoo_notifications.contact_routing');
    $this->assertSame('first@example.org,second@example.org,region@example.org', $router->delivery($this->submission(1, 'ES'))['to']);
    $this->assertSame('first@example.org,second@example.org,city@example.org', $router->delivery($this->submission(2, 'Spain', ' MÁLAGA '))['to']);
  }

  /**
   * Admin settings control rotation, scope, target reason and recipients.
   */
  public function testOverrides(): void {
    $router = $this->services([
      'general' => ['help@example.org'],
      'rotation_enabled' => FALSE,
    ])->get('labdoo_notifications.contact_routing');
    $submission = $this->submission(1);
    $router->complete($submission);
    $this->assertSame('help@example.org', $router->delivery($submission)['to']);
    $this->assertFalse($this->state->has('counter'));
    $router = $this->services(['laptop_scope' => 'all', 'laptop_reason' => '3'])->get('labdoo_notifications.contact_routing');
    $this->assertFalse($router->delivery($this->submission(2))['special']);
    $this->assertSame(self::GENERAL . ',ana@example.org,contact-D@Labdoo.org', $router->delivery($this->submission(2, 'DE', '', 3))['to']);
    $router = $this->services(['laptop_enabled' => FALSE])->get('labdoo_notifications.contact_routing');
    $this->assertFalse($router->delivery($this->submission(2))['special']);
  }

  /**
   * The admin form normalizes names and rejects invalid recipient lists.
   */
  public function testFormValidation(): void {
    $form = ContactRoutingForm::create($this->services());
    $form->setStringTranslation($this->getStringTranslationStub());
    $state = new FormState();
    $elements = $form->buildForm([], $state);
    foreach ($elements as $name => $element) {
      if (isset($element['#default_value'])) {
        $state->setValue($name, $element['#default_value']);
      }
    }
    $state->setValue('countries', 'España = first@example.org, second@example.org');
    $form->validateForm($elements, $state);
    $this->assertSame([], $state->getErrors());
    $settings = $state->get('routing');
    $this->assertSame(self::POOL, $settings['volunteers']);
    $this->assertSame('ES', $settings['countries'][0]['match']);
    $this->assertSame(['first@example.org', 'second@example.org'], $settings['countries'][0]['emails']);
    $state->setValue('countries', "DE = first@example.org\nAlemania = second@example.org");
    $state->setValue('cities', 'Madrid = bad');
    $state->setValue('volunteers', '');
    $form->validateForm($elements, $state);
    foreach (['countries', 'cities', 'volunteers'] as $name) {
      $this->assertArrayHasKey($name, $state->getErrors());
    }
    $state->clearErrors();
  }

}
