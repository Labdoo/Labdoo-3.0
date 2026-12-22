<?php

declare(strict_types=1);

namespace Labdoo\Tests\Unit;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\geocoder\GeocoderProviderInterface;
use Drupal\geocoder\ProviderInterface;
use Drupal\geocoder\ProviderPluginManager;
use Drupal\labdoo_common\Service\GeocoderDecorator;
use Drupal\Tests\UnitTestCase;
use Geocoder\Model\AddressBuilder;
use Geocoder\Model\AddressCollection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Exercises the real contributed provider loop with offline failures.
 */
#[CoversClass(GeocoderDecorator::class)]
#[Group('labdoo_common')]
class GeocoderLoggingTest extends UnitTestCase {

  /**
   * Builds a geocoder whose only logger is the test channel.
   */
  private function geocoder(LoggerChannelInterface $channel): GeocoderDecorator {
    new Settings([]);
    $container = new ContainerBuilder();
    $state = $this->createMock(StateInterface::class);
    $state->method('get')->willReturn(FALSE);
    $container->set('state', $state);
    \Drupal::setContainer($container);
    $factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $factory->method('get')->with('geocoder')->willReturn($channel);
    $geocoder = new GeocoderDecorator(
      $this->getConfigFactoryStub(['geocoder.settings' => []]),
      $this->createMock(ProviderPluginManager::class),
      $this->createMock(ModuleHandlerInterface::class),
    );
    $geocoder->setLoggerFactory($factory);
    return $geocoder;
  }

  /**
   * Wraps a simulated plugin in a provider entity.
   */
  private function provider(ProviderInterface $plugin): GeocoderProviderInterface {
    $provider = $this->createMock(GeocoderProviderInterface::class);
    $provider->method('getPlugin')->willReturn($plugin);
    return $provider;
  }

  /**
   * A rejected reverse lookup cannot disclose URL parameters or response text.
   */
  public function testReverseDenied(): void {
    $channel = $this->createMock(LoggerChannelInterface::class);
    $channel->expects($this->once())->method('log')
      ->with('warning', 'Geocoding request denied by the provider.', []);
    $channel->expects($this->never())->method('warning');
    $plugin = $this->createMock(ProviderInterface::class);
    $plugin->method('reverse')->willThrowException(new \RuntimeException(
      'API access denied. Request: https://example.invalid/?key=private-fixture&latlng=1,2 - Message: secret echoed',
    ));
    $this->assertNull($this->geocoder($channel)->reverse('1', '2', [$this->provider($plugin)]));
  }

  /**
   * Unexpected errors are safe even when the next provider succeeds.
   */
  public function testForwardFallback(): void {
    $channel = $this->createMock(LoggerChannelInterface::class);
    $channel->expects($this->once())->method('log')
      ->with('warning', 'Geocoding request failed.', []);
    $channel->expects($this->never())->method('warning');
    $first = $this->createMock(ProviderInterface::class);
    $first->method('geocode')->willThrowException(new \RuntimeException('private address, token and response'));
    $second = $this->createMock(ProviderInterface::class);
    $result = new AddressCollection([(new AddressBuilder('fixture'))->build()]);
    $second->method('geocode')->willReturn($result);
    $this->assertSame($result, $this->geocoder($channel)->geocode('fixture', [
      $this->provider($first),
      $this->provider($second),
    ]));
  }

}
