<?php

class CRM_Mailutils_BAO_MailutilsThread extends CRM_Mailutils_DAO_MailutilsThread {

  /**
   * Find or create a thread for a message
   *
   * Matching strategies, in order of priority:
   * 1. In-Reply-To refers to a message with the same normalized subject
   * 2. a message with the same normalized subject replies to this message
   *    (messages may be processed out of order)
   * 3. auto-replies: In-Reply-To refers to a message, regardless of subject
   *
   * @param array $params
   *   subject_normalized, message_id, in_reply_to and headers (JSON)
   *
   * @return int thread ID
   */
  public static function resolveThreadByMessage(array $params) {
    $subject = self::quote($params['subject_normalized'] ?? '');
    $baseQuery = "FROM civicrm_mailutils_message message
                  JOIN civicrm_mailutils_thread thread ON thread.id = message.mailutils_thread_id";
    $parts = [];

    if (!empty($params['in_reply_to'])) {
      $inReplyTo = self::quote($params['in_reply_to']);
      $parts[] = "SELECT 1 AS priority, thread.id {$baseQuery}
                  WHERE message.subject_normalized = {$subject} AND message.message_id = {$inReplyTo}";
    }

    if (!empty($params['message_id'])) {
      $messageId = self::quote($params['message_id']);
      $parts[] = "SELECT 2 AS priority, thread.id {$baseQuery}
                  WHERE message.subject_normalized = {$subject} AND message.in_reply_to = {$messageId}";
    }

    $headers = json_decode($params['headers'] ?? '', TRUE) ?? [];
    $autoSubmitted = (array) ($headers['Auto-Submitted'] ?? []);
    if (!empty($params['in_reply_to']) && in_array('auto-replied', $autoSubmitted)) {
      $inReplyTo = self::quote($params['in_reply_to']);
      $parts[] = "SELECT 3 AS priority, thread.id {$baseQuery}
                  WHERE message.message_id = {$inReplyTo}";
    }

    // TODO: match based on References header

    $threadId = NULL;
    if ($parts) {
      // UNION tends to be faster than many ORs
      $threadId = CRM_Core_DAO::singleValueQuery(
        'SELECT id FROM (' . implode("\nUNION ALL\n", $parts) . ') candidates ORDER BY priority LIMIT 1'
      );
    }

    if (empty($threadId)) {
      // no matching threads, create a new one
      $threadId = \Civi\Api4\MailutilsThread::create(FALSE)
        ->execute()
        ->first()['id'];
    }
    return $threadId;
  }

  private static function quote(string $value): string {
    return "'" . CRM_Utils_Type::escape($value, 'String') . "'";
  }

}
