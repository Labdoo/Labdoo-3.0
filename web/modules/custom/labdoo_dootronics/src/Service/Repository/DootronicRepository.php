<?php

namespace Drupal\labdoo_dootronics\Service\Repository;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\labdoo_common\Event\InvalidateCacheTagsEvent;
use Drupal\labdoo_dootronics\Service\SequenceManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Dootronic repository.
 *
 * Developed by Natiboo <info@natiboo.es>
 *
 * @license https://www.gnu.org/licenses/agpl-3.0.en.html GNU AFFERO GENERAL PUBLIC LICENSE
 * @link http://natiboo.es
 */
class DootronicRepository implements DootronicRepositoryInterface {

  /**
   * The sequence manager.
   *
   * @var \Drupal\labdoo_dootronics\Service\SequenceManagerInterface
   */
  protected SequenceManagerInterface $sequenceManager;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected AccountProxyInterface $currentUser;

  /**
   * The event dispatcher.
   *
   * @var \Symfony\Component\EventDispatcher\EventDispatcherInterface
   */
  protected EventDispatcherInterface $eventDispatcher;

  /**
   * The database service.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected Connection $database;

  /**
   * The entity field manager.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected EntityFieldManagerInterface $entityFieldManager;

  /**
   * DootronicRepository constructor.
   *
   * @param \Drupal\labdoo_dootronics\Service\SequenceManagerInterface $sequenceManager
   *   The sequence manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerChannelFactory
   *   The logger channel factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Drupal\Core\Database\Connection $database
   *   The database service.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   */
  public function __construct(
    SequenceManagerInterface $sequenceManager,
    EntityTypeManagerInterface $entityTypeManager,
    LoggerChannelFactoryInterface $loggerChannelFactory,
    AccountProxyInterface $currentUser,
    EventDispatcherInterface $eventDispatcher,
    Connection $database,
    EntityFieldManagerInterface $entityFieldManager,
  ) {
    $this->sequenceManager = $sequenceManager;
    $this->entityTypeManager = $entityTypeManager;
    $this->logger = $loggerChannelFactory->get('labdoo_dootronics');
    $this->currentUser = $currentUser;
    $this->eventDispatcher = $eventDispatcher;
    $this->database = $database;
    $this->entityFieldManager = $entityFieldManager;
  }

  /**
   * {@inheritDoc}
   */
  public function generateId(): string {
    $sequenceNumber = $this->sequenceManager->get();
    $this->sequenceManager->commit();

    return str_pad((string) $sequenceNumber, 9, '0', STR_PAD_LEFT);
  }

  /**
   * {@inheritDoc}
   */
  public function updateId(int $sequenceNumber): string {
    $this->sequenceManager->commit();

    return str_pad((string) $sequenceNumber, 9, '0', STR_PAD_LEFT);
  }

  /**
   * {@inheritDoc}
   */
  public function load(int $dootronicId): ?NodeInterface {
    try {
      return $this->entityTypeManager
        ->getStorage('node')
        ->load($dootronicId);
    }
    catch (InvalidPluginDefinitionException | PluginNotFoundException $e) {
      $errorMessage = sprintf(
        'Error loading Dootronics by properties: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return NULL;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function loadByLabel(string $dootronicLabel): ?NodeInterface {
    try {
      $result = $this->entityTypeManager
        ->getStorage('node')
        ->loadByProperties([
          'type' => 'dootronic',
          'title' => $dootronicLabel,
        ]);

      $result = reset($result);

      return !empty($result) ? $result : NULL;
    }
    catch (InvalidPluginDefinitionException | PluginNotFoundException $e) {
      $errorMessage = sprintf(
        'Error loading Dootronics by properties: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return NULL;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function loadByProperties(array $properties): array {
    try {
      return $this->entityTypeManager
        ->getStorage('node')
        ->loadByProperties($properties);
    }
    catch (InvalidPluginDefinitionException | PluginNotFoundException $e) {
      $errorMessage = sprintf(
        'Error loading Dootronics by properties: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return [];
    }
  }

  /**
   * {@inheritDoc}
   */
  public function loadByIds(array $dootronicIds): array {
    try {
      return $this->entityTypeManager
        ->getStorage('node')
        ->loadMultiple($dootronicIds);
    }
    catch (InvalidPluginDefinitionException | PluginNotFoundException $e) {
      $errorMessage = sprintf(
        'Error loading Dootronics by properties: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return [];
    }
  }

  /**
   * {@inheritDoc}
   */
  public function saveEntity(NodeInterface $dootronic): bool {
    try {
      // Normalize Drupal's integer storage status to this API's boolean result.
      return (bool) $dootronic->save();
    }
    catch (EntityStorageException $e) {
      $errorMessage = sprintf(
        'Error saving Dootronics: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return FALSE;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function generateQrCode(
    NodeInterface $dootronic,
    int $size = 60,
  ): string {
    $url = Url::fromRoute(
      'labdoo_dootronics.view_dootronic',
      [
        'dootronicLabel' => $dootronic->label(),
      ]
    )
      ->setAbsolute()
      ->toString();

    return sprintf(
      'https://api.qrserver.com/v1/create-qr-code/?size=%dx%d&data=%s',
      $size,
      $size,
      $url
    );
  }

  /**
   * {@inheritDoc}
   */
  public function computeWattHours(NodeInterface $dootronic): string {
    $volts = $dootronic->get('field_volts')->value;
    $ampHours = $dootronic->get('field_amp_hours')->value;
    if (empty($volts) || empty($ampHours)) {
      return 'Not available';
    }

    $wattHours = round($volts * $ampHours / 1000, 1);

    return $wattHours . 'Wh';
  }

  /**
   * {@inheritDoc}
   */
  public function follow(NodeInterface $dootronic): bool {
    if ($this->isCurrentUserFollowingDootronic($dootronic) !== FALSE) {
      $this->clearCacheTag($dootronic);
      return TRUE;
    }
    $dootronic
      ->get('field_edoo_additional_followers')
      ->appendItem($this->currentUser->id());

    try {
      if ($dootronic->save()) {
        $this->clearCacheTag($dootronic);

        return TRUE;
      }

      return FALSE;
    }
    catch (EntityStorageException $e) {
      $errorMessage = sprintf(
        'Error following Dootronics %d with user %d: %s',
        $dootronic->id(),
        $this->currentUser->id(),
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return FALSE;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function unfollow(NodeInterface $dootronic): bool {
    $delta = $this->isCurrentUserFollowingDootronic($dootronic);
    while ($delta !== FALSE) {
      $additionalFollowers = $dootronic->get('field_edoo_additional_followers');
      $additionalFollowers->removeItem($delta);
      $delta = $this->isCurrentUserFollowingDootronic($dootronic);
    }

    try {
      if ($dootronic->save()) {
        $this->clearCacheTag($dootronic);

        return TRUE;
      }

      return FALSE;
    }
    catch (EntityStorageException $e) {
      $errorMessage = sprintf(
        'Error unfollowing Dootronics %d with user %d: %s',
        $dootronic->id(),
        $this->currentUser->id(),
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return FALSE;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function togglePickMeUp(NodeInterface $dootronic, bool $status): bool {
    $dootronic->set('field_pick_me_up', $status);

    try {
      if ($dootronic->save()) {
        $this->clearCacheTag($dootronic, TRUE);

        return TRUE;
      }

      return FALSE;
    }
    catch (EntityStorageException $e) {
      $errorMessage = sprintf(
        'Error toggling pick me up for Dootronics %d with user %d: %s',
        $dootronic->id(),
        $this->currentUser->id(),
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return FALSE;
    }
  }

  /**
   * {@inheritDoc}
   */
  public function isCurrentUserFollowingDootronic(NodeInterface $dootronic) {
    $additionalFollowers = $dootronic->get('field_edoo_additional_followers');
    $delta = FALSE;
    $i = 0;

    foreach ($additionalFollowers->getValue() as $value) {
      if ((int) $this->currentUser->id() === (int) $value['target_id']) {
        $delta = $i;

        break;
      }
      ++$i;
    }

    return $delta;
  }

  /**
   * {@inheritdoc}
   */
  public function getDootronicsInRange(
    int $startingDootronicId,
    int $endingDootronicId,
  ): array {
    try {
      if ($startingDootronicId > $endingDootronicId) {
        [$startingDootronicId, $endingDootronicId] = [$endingDootronicId, $startingDootronicId];
      }

      $result = $this->database
        ->select('node_field_data', 'nfd')
        ->fields('nfd')
        ->condition('nfd.type', 'dootronic')
        ->condition('nfd.nid', [$startingDootronicId, $endingDootronicId], 'BETWEEN')
        ->execute()
        ->fetchAllAssoc('nid');

      if (empty($result)) {
        return [];
      }

      return $this->entityTypeManager
        ->getStorage('node')
        ->loadMultiple(array_keys($result));
    }
    catch (\Exception $e) {
      $errorMessage = sprintf(
        'Error loading dootronics in range: %s',
        $e->getMessage()
      );
      $this->logger->error($errorMessage);

      return [];
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getfieldAllowedValues(
    string $entityType,
    string $bundle,
    string $fieldName,
  ): array {
    $fieldDefinitions = $this->entityFieldManager->getFieldDefinitions($entityType, $bundle);
    if (!isset($fieldDefinitions[$fieldName])) {
      return [];
    }

    $fieldDefinition = $fieldDefinitions[$fieldName];
    if (!$fieldDefinition instanceof FieldConfig) {
      return [];
    }

    $settings = $fieldDefinition->getSettings();
    if (!isset($settings['allowed_values']) || !is_array($settings['allowed_values'])) {
      return [];
    }

    return $settings['allowed_values'];
  }

  /**
   * {@inheritDoc}
   */
  public function clone(NodeInterface $originalDootronic): NodeInterface {
    $newDootronic = $this->entityTypeManager
      ->getStorage('node')
      ->create([
        'type' => $originalDootronic->bundle(),
      ]);

    $ignoredFields = [
      'nid',
      'uuid',
      'vid',
      'uid',
      'created',
      'changed',
      'revision_timestamp',
      'revision_uid',
      'revision_log',
    ];

    foreach ($originalDootronic->getFields() as $fieldName => $field) {
      if (in_array($fieldName, $ignoredFields)) {
        continue;
      }

      $newDootronic->set($fieldName, $originalDootronic->get($fieldName)->getValue());
    }

    $newDootronic->setOwnerId($this->currentUser->id());
    $newDootronic->setRevisionUserId($this->currentUser->id());
    $newDootronic->set('title', '');
    $newDootronic->set('field_tagged', FALSE);

    return $newDootronic;
  }

  /**
   * {@inheritDoc}
   */
  public function setDootronicExternalData(
    NodeInterface $dootronic,
    array $data,
    string $tag,
    bool $edoovillageOnly,
  ): void {
    // Dootronic's tag.
    $dootronic->set('title', $tag);

    // Set the status.
    // For example, some laptops may be tagged as S5 (waiting for repairs).
    $status = $data['state'] ?? 'S2';
    $dootronic->set('field_dootronic_status', $status);

    // Edoovillage.
    $this->setDootronicExternalValue($dootronic, $data, 'edoovillage', 'field_edoovillage_destination');

    if ($edoovillageOnly) {
      return;
    }

    // Model.
    $modelData = [];
    if (isset($data['manufacturer'])) {
      $modelData[] = $data['manufacturer'];
    }
    if (isset($data['device_model'])) {
      $modelData[] = $data['device_model'];
    }
    if (isset($data['product_name'])) {
      $modelData[] = $data['product_name'];
    }
    $dootronic->set('field_model', implode('; ', $modelData));

    // Serial number.
    $this->setDootronicExternalValue($dootronic, $data, 'serial_no', 'field_serial_number');

    // Number of cores.
    if (isset($data['cpu_count'])) {
      $possibleCoreCount = $this->getfieldAllowedValues(
        $dootronic->getEntityTypeId(),
        $dootronic->bundle(),
        'field_cpu_type'
      );
      $maxCoreCount = intval(end($possibleCoreCount));
      $coreCount = intval($data['cpu_count']);
      if ($coreCount > $maxCoreCount) {
        $coreCount = $maxCoreCount;
      }
      $dootronic->set('field_cpu_type', $coreCount);
    }

    // CPU speed.
    $this->setDootronicExternalValue($dootronic, $data, 'cpu_speed_mhz', 'field_cpu');

    // Memory size.
    $this->setDootronicExternalValue($dootronic, $data, 'memory_size_mb', 'field_memory');

    // Disk size.
    $diskSize = 0;
    if (isset($data['disk1_size_gb'])) {
      $diskSize += intval($data['disk1_size_gb']);
    }
    if (isset($data['disk2_size_gb'])) {
      $diskSize += intval($data['disk2_size_gb']);
    }
    $dootronic->set('field_hard_drive', $diskSize);

    // Operating system.
    $this->setDootronicExternalValue($dootronic, $data, 'os_version', 'field_current_operating_system');

    // Notes.
    $additionalNotes = [];
    if (isset($data['notes'])) {
      $additionalNotes[] = $data['notes'];
    }
    if (isset($data['collected_via'])) {
      $additionalNotes[] = 'Collected via: ' . $data['collected_via'];
    }
    if (isset($data['donor_name'])) {
      $additionalNotes[] = 'Donated by: ' . $data['donor_name'];
    }
    if (isset($data['collection_date'])) {
      $additionalNotes[] = 'Collection date: ' . $data['collection_date'];
    }
    $dootronic->set('field_doojects_additional_notes', implode('; ', $additionalNotes));

    // Technical notes.
    $technicalNotes = [];
    if (isset($data['ts'])) {
      $technicalNotes[] = 'Date of quality check: ' . $data['ts'];
    }
    if (isset($data['cpu_model'])) {
      $technicalNotes[] = 'CPU model: ' . $data['cpu_model'];
    }
    if (isset($data['disk1_model'])) {
      $technicalNotes[] = 'disk1_model: ' . $data['disk1_model'];
    }
    if (isset($data['disk1_type'])) {
      $technicalNotes[] = 'disk1_type: ' . $data['disk1_type'];
    }
    if (isset($data['disk2_model'])) {
      $technicalNotes[] = 'disk2_model: ' . $data['disk2_model'];
    }
    if (isset($data['disk2_type'])) {
      $technicalNotes[] = 'disk2_type: ' . $data['disk2_type'];
    }
    if (isset($data['quality_check'])) {
      $technicalNotes[] = 'Failed quality check: ' . $data['quality_check'];
    }
    $dootronic->set('field_technical_notes', implode('; ', $technicalNotes));

    // Additional emails.
    if (isset($data['donor_email'])) {
      $dootronic->set('field_edoo_additional_notif_em', explode(',', $data['donor_email']));
    }
    else {
      $dootronic->set('field_edoo_additional_notif_em', []);
    }

    // Weight.
    if (isset($data['laptop_weight_kg'])) {
      $dootronic->set('field_weight', floatval($data['laptop_weight_kg']));
    }
    else {
      $dootronic->set('field_weight', NULL);
    }

    // Voltage and ampers.
    if (isset($data['battery_voltage'])) {
      $voltage = floatval($data['battery_voltage']);
      $dootronic->set('field_volts', $voltage);
      if ($voltage !== 0.0 && isset($data['battery_energy_mwh'])) {
        $ampHourInt = intval(floatval($data['battery_energy_mwh']) / $voltage);
        $dootronic->set('field_amp_hours', $ampHourInt);
      }
    }

    // Keyboard type.
    $this->setDootronicExternalValue($dootronic, $data, 'keyboard_layout', 'field_keyboard_type');

    // Hub.
    if (isset($data['hub'])) {
      $dootronic->set('field_hub', explode(',', $data['hub']));
    }
  }

  /**
   * Sets an external value.
   *
   * @param \Drupal\node\NodeInterface $dootronic
   *   The dootronic entity.
   * @param array $data
   *   The external data.
   * @param string $dataKey
   *   The external data key.
   * @param string $fieldName
   *   The dootronic field name.
   *
   * @return void
   *   The resulting value.
   */
  protected function setDootronicExternalValue(
    NodeInterface $dootronic,
    array $data,
    string $dataKey,
    string $fieldName,
  ): void {
    if (isset($data[$dataKey])) {
      $dootronic->set($fieldName, $data[$dataKey]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getPreviousDootronicByTitle(string $title): int {
    $query = $this->database->select('node_field_data', 'n');
    $query->join('node', 'base', 'n.nid = base.nid');
    $query->addField('n', 'nid');
    $query->condition('n.title', $title, '<');
    $query->condition('n.type', 'dootronic');
    $query->condition('n.status', 1);
    $query->orderBy('n.title', 'DESC');
    $query->range(0, 1);
    try {
      $prevNid = $query->execute()->fetchField();
    }
    catch (\Exception $e) {
      $this->logger->error('Error retrieving the previous dootronic for %title: %message', [
        '%title' => $title,
        '%message' => $e->getMessage(),
      ]);

      return -1;
    }

    if ($prevNid) {
      return (int) $prevNid;
    }

    // Wrap around to the last one by title.
    $query = $this->database->select('node_field_data', 'n');
    $query->join('node', 'base', 'n.nid = base.nid');
    $query->addField('n', 'nid');
    $query->condition('n.type', 'dootronic');
    $query->condition('n.status', 1);
    $query->orderBy('n.title', 'DESC');
    $query->range(0, 1);
    return (int) $query->execute()->fetchField();
  }

  /**
   * {@inheritdoc}
   */
  public function getNextDootronicByTitle(string $title): int {
    $query = $this->database->select('node_field_data', 'n');
    $query->join('node', 'base', 'n.nid = base.nid');
    $query->addField('n', 'nid');
    $query->condition('n.title', $title, '>');
    $query->condition('n.type', 'dootronic');
    $query->condition('n.status', 1);
    $query->orderBy('n.title', 'ASC');
    $query->range(0, 1);
    try {
      $nextNid = $query->execute()->fetchField();
    }
    catch (\Exception $e) {
      $this->logger->error('Error retrieving the next dootronic for %title: %message', [
        '%title' => $title,
        '%message' => $e->getMessage(),
      ]);

      return -1;
    }

    if ($nextNid) {
      return (int) $nextNid;
    }

    // Wrap around to the first one by title.
    $query = $this->database->select('node_field_data', 'n');
    $query->join('node', 'base', 'n.nid = base.nid');
    $query->addField('n', 'nid');
    $query->condition('n.type', 'dootronic');
    $query->condition('n.status', 1);
    $query->orderBy('n.title', 'ASC');
    $query->range(0, 1);
    return (int) $query->execute()->fetchField();
  }

  /**
   * Invalidates the dootronic cache tag.
   *
   * @param \Drupal\node\NodeInterface $dootronic
   *   The entity.
   * @param bool $forAllUsers
   *   If set to TRUE, the cache will be regenerated for all users.
   *
   * @return void
   *   The resulting value.
   */
  protected function clearCacheTag(
    NodeInterface $dootronic,
    bool $forAllUsers = FALSE,
  ): void {
    if ($forAllUsers) {
      $tag = sprintf(
        'dootronic:%d',
        $dootronic->id()
      );
    }
    else {
      $tag = sprintf(
        'dootronic:%d:%d',
        $dootronic->id(),
        $this->currentUser->id()
      );
    }
    // Refresh the actor's block before the redirect, including repeated clicks.
    if (!$forAllUsers) {
      Cache::invalidateTags([$tag]);
    }
    $event = new InvalidateCacheTagsEvent();
    $event->setCacheTags([$tag]);
    $this->eventDispatcher->dispatch(
      $event,
      InvalidateCacheTagsEvent::EVENT_NAME
    );
  }

  /**
   * {@inheritdoc}
   */
  public function invalidateCache(int $dootronicId): void {
    $tag = sprintf('dootronic:%d', $dootronicId);

    $event = new InvalidateCacheTagsEvent();
    $event->setCacheTags([$tag]);
    $this->eventDispatcher->dispatch(
      $event,
      InvalidateCacheTagsEvent::EVENT_NAME
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getStats(?int $userId = NULL): array {
    $query = $this->database->select('node_field_data', 'n');
    $query->condition('n.type', 'dootronic');
    $query->condition('n.status', 1);

    if ($userId !== NULL) {
      $query->condition('n.uid', $userId);
    }

    $query->innerJoin('node__field_dootronic_status', 'f_status', 'n.nid = f_status.entity_id AND f_status.deleted = 0');
    $query->fields('f_status', ['field_dootronic_status_value']);
    $query->addExpression('COUNT(n.nid)', 'count');
    $query->groupBy('f_status.field_dootronic_status_value');

    $results = $query->execute()->fetchAllKeyed();

    return $results;
  }

}
