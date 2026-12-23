<?php

namespace Drupal\reusable_county_map\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Drupal\taxonomy\Entity\Term;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Provides a reusable Missouri county map block.
 *
 * @Block(
 *   id = "reusable_county_map_block",
 *   admin_label = @Translation("Reusable County Map"),
 *   category = @Translation("Maps")
 * )
 */
class ReusableCountyMapBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Module extension list.
   */
  protected ModuleExtensionList $moduleExtensionList;

  /**
   * Constructs the block.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager, ModuleExtensionList $module_extension_list) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
    $this->moduleExtensionList = $module_extension_list;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('extension.list.module')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'title' => 'County Map',
      'county_vocabulary' => 'counties',
      'default_color' => '#44C0DE',
      'link_mode' => 'anchor',
      'anchor_base_path' => '/county-directory',
      'anchor_suffix' => 'Providers',
      'wildcard_url' => '/county-directory/{county}',
      'api_url' => '',
      'open_links_new_window' => FALSE,
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state) {
    $config = $this->getConfiguration();
    $vocabularies = $this->entityTypeManager->getStorage('taxonomy_vocabulary')->loadMultiple();
    $vocabulary_options = [];
    foreach ($vocabularies as $vocabulary) {
      $vocabulary_options[$vocabulary->id()] = $vocabulary->label();
    }

    $form['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Map title'),
      '#default_value' => $config['title'],
    ];

    $form['county_vocabulary'] = [
      '#type' => 'select',
      '#title' => $this->t('County taxonomy vocabulary'),
      '#options' => $vocabulary_options,
      '#default_value' => $config['county_vocabulary'],
      '#description' => $this->t('Terms should match the county names in the GeoJSON file, such as Boone, Cole, Camden, etc.'),
    ];

    $form['default_color'] = [
      '#type' => 'color',
      '#title' => $this->t('Default county color'),
      '#default_value' => $config['default_color'],
      '#description' => $this->t('Used when a county term does not have field_county_color set.'),
    ];

    $form['link_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('County click behavior'),
      '#options' => [
        'anchor' => $this->t('Anchor on another node/page'),
        'wildcard' => $this->t('Wildcard URL'),
        'term_link' => $this->t('County term link field'),
        'api' => $this->t('API URL'),
        'none' => $this->t('Do not redirect; show text only'),
      ],
      '#default_value' => $config['link_mode'],
      '#description' => $this->t('Use anchor mode for pages with county anchor tags, wildcard mode for URLs using {county}, or API mode for an endpoint using {county}.'),
    ];

    $form['anchor_base_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Anchor base path'),
      '#default_value' => $config['anchor_base_path'],
      '#description' => $this->t('Example: /behavioral-health/satop/locate/directory'),
    ];

    $form['anchor_suffix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Anchor suffix'),
      '#default_value' => $config['anchor_suffix'],
      '#description' => $this->t('Example: Providers creates #BooneProviders. Leave blank for #Boone.'),
    ];

    $form['wildcard_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Wildcard URL'),
      '#default_value' => $config['wildcard_url'],
      '#description' => $this->t('Use {county}, {county_slug}, or {county_anchor}. Example: /programs/{county_slug}'),
    ];

    $form['api_url'] = [
      '#type' => 'url',
      '#title' => $this->t('API URL'),
      '#default_value' => $config['api_url'],
      '#description' => $this->t('Use {county} or {county_slug}. The response should return JSON. The module will display simple returned text/title fields when possible.'),
    ];

    $form['open_links_new_window'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Open county links in a new window'),
      '#default_value' => $config['open_links_new_window'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    foreach (['title', 'county_vocabulary', 'default_color', 'link_mode', 'anchor_base_path', 'anchor_suffix', 'wildcard_url', 'api_url', 'open_links_new_window'] as $key) {
      $this->configuration[$key] = $form_state->getValue($key);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $config = $this->getConfiguration();
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadTree($config['county_vocabulary'], 0, NULL, TRUE);
    $county_data = [];
    $county_options = [];

    foreach ($terms as $term) {
      if (!$term instanceof Term) {
        continue;
      }
      $name = $term->label();
      $color = !$term->get('field_county_color')->isEmpty() ? $term->get('field_county_color')->value : $config['default_color'];
      $text = !$term->get('field_county_text')->isEmpty() ? $term->get('field_county_text')->value : '';
      $term_link = '';
      if ($term->hasField('field_county_link') && !$term->get('field_county_link')->isEmpty()) {
        $term_link = $term->get('field_county_link')->first()->getUrl()->toString();
      }
      $county_data[$name] = [
        'name' => $name,
        'slug' => $this->countySlug($name),
        'anchor' => $this->countyAnchor($name, $config['anchor_suffix']),
        'color' => $this->sanitizeHexColor($color, $config['default_color']),
        'text' => $text,
        'termLink' => $term_link,
      ];
      $county_options[$name] = $name;
    }
    ksort($county_options);

    $map_id = 'reusable-county-map-' . $this->getPluginId() . '-' . substr(hash('sha256', serialize($this->getConfiguration())), 0, 8);
    $module_path = '/' . $this->moduleExtensionList->getPath('reusable_county_map');

    return [
      '#theme' => 'reusable_county_map',
      '#map_id' => $map_id,
      '#title' => $config['title'],
      '#county_options' => $county_options,
      '#attached' => [
        'library' => ['reusable_county_map/county_map'],
        'drupalSettings' => [
          'reusableCountyMap' => [
            $map_id => [
              'geoJsonUrl' => $module_path . '/js/data/mocounties.json',
              'defaultColor' => $config['default_color'],
              'linkMode' => $config['link_mode'],
              'anchorBasePath' => $config['anchor_base_path'],
              'anchorSuffix' => $config['anchor_suffix'],
              'wildcardUrl' => $config['wildcard_url'],
              'apiUrl' => $config['api_url'],
              'openLinksNewWindow' => (bool) $config['open_links_new_window'],
              'counties' => $county_data,
            ],
          ],
        ],
      ],
    ];
  }

  /**
   * Builds a URL-safe county slug.
   */
  protected function countySlug(string $county_name): string {
    $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($county_name));
    return trim($slug, '-');
  }

  /**
   * Builds an anchor ID-friendly county string.
   */
  protected function countyAnchor(string $county_name, string $suffix = ''): string {
    $anchor = preg_replace('/[^A-Za-z0-9]/', '', $county_name);
    return $anchor . $suffix;
  }

  /**
   * Validates a hex color value.
   */
  protected function sanitizeHexColor(?string $color, string $fallback): string {
    $color = trim((string) $color);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : $fallback;
  }

}
