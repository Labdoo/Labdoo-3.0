<?php

declare(strict_types=1);

namespace Drupal\labdoo_common\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\labdoo_common\Service\TranslationAgentRegistry;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Documents translation models without exposing private server settings.
 */
final class TranslationModelsController extends ControllerBase {

  /**
   * Constructs the read-only model overview.
   */
  public function __construct(private readonly TranslationAgentRegistry $agents) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('labdoo_common.translation_agents'));
  }

  /**
   * Lists only display names and approved models from the current registry.
   */
  public function overview(): array {
    $rows = [];
    foreach ($this->agents->profiles() as $profile) {
      $models = $profile['models'] ?? [];
      $rows[] = [
        ['data' => ['#plain_text' => $profile['label']]],
        ['data' => $models ? ['#plain_text' => implode(', ', $models)] : ['#markup' => $this->t('Agent default model')]],
      ];
    }
    return [
      '#cache' => ['max-age' => 0],
      'profiles' => [
        '#type' => 'table',
        '#header' => [$this->t('Translation agent'), $this->t('Model')],
        '#rows' => $rows,
        '#empty' => $this->t('No translation agents are available. Ask a site administrator to configure an agent.'),
      ],
      'instructions' => [
        '#theme' => 'item_list',
        '#list_type' => 'ol',
        '#items' => [
          $this->t('Ask the server administrator to set @profiles in the private @file file.', [
            '@profiles' => '$settings[\'labdoo_translation_agents\']',
            '@file' => 'settings.php',
          ]),
          $this->t('Set @fields for each agent and list approved models in @models. See @guide.', [
            '@fields' => 'label, adapter, binary',
            '@models' => 'models',
            '@guide' => 'translations/custom/README.md',
          ]),
          $this->t('Restart the translation workers and reload this page.'),
        ],
      ],
      'back' => [
        '#type' => 'link',
        '#title' => $this->t('AI translations'),
        '#url' => Url::fromRoute('labdoo_common.translations'),
      ],
    ];
  }

}
