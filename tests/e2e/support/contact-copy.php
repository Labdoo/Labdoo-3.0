<?php

/**
 * @file
 * Return only the message IDs from a single isolated contact form submission.
 */

declare(strict_types=1);

require __DIR__ . '/assert-isolated.php';

$token = getenv('LABDOO_CONTACT_TOKEN');
if (!is_string($token) || !preg_match('/^contact-[a-f0-9]{16}$/D', $token)) {
  throw new RuntimeException('Invalid contact test token.');
}
$ids = [];
foreach (\Drupal::state()->get('system.test_mail_collector', []) as $message) {
  if (str_contains($message['subject'], $token) && str_contains($message['body'], $token)) {
    $ids[] = $message['id'];
  }
}
echo 'CONTACT:' . json_encode($ids, JSON_THROW_ON_ERROR);
