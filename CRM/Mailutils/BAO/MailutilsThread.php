<?php

class CRM_Mailutils_BAO_MailutilsThread extends CRM_Mailutils_DAO_MailutilsThread {

  /**
   * Messages from the same sender with the same subject are only threaded
   * together if they are at most this many days apart
   */
  const SENDER_THREAD_DAYS = 30;

  /**
   * Find or create a thread for a message
   *
   * Matching strategies, in order of priority:
   * 1. In-Reply-To refers to a message with the same normalized subject
   * 2. a message with the same normalized subject replies to this message
   *    (messages may be processed out of order)
   * 3. the most recent message from the same sender with the same (non-empty)
   *    normalized subject in the same mailbox, at most SENDER_THREAD_DAYS apart
   * 4. auto-replies: In-Reply-To refers to a message, regardless of subject
   *
   * @param array $params
   *   subject_normalized, message_id, in_reply_to, headers (JSON) and,
   *   for strategy 3, from_email, mail_setting_id and activity_id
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

    if (!empty($params['from_email']) && !empty($params['mail_setting_id']) && ($params['subject_normalized'] ?? '') !== '') {
      $fromPartyType = (int) CRM_Core_PseudoConstant::getKey('CRM_Mailutils_BAO_MailutilsMessageParty', 'party_type_id', 'from');
      $fromEmail = self::quote($params['from_email']);
      $mailSettingId = (int) $params['mail_setting_id'];
      $referenceDate = 'NOW()';
      if (!empty($params['activity_id'])) {
        $activityId = (int) $params['activity_id'];
        $referenceDate = "COALESCE((SELECT activity_date_time FROM civicrm_activity WHERE id = {$activityId}), NOW())";
      }
      $days = self::SENDER_THREAD_DAYS;
      $parts[] = "SELECT 3 AS priority, id FROM (
                    SELECT thread.id {$baseQuery}
                    JOIN civicrm_mailutils_message_party party ON party.mailutils_message_id = message.id
                    JOIN civicrm_activity activity ON activity.id = message.activity_id
                    WHERE message.subject_normalized = {$subject}
                      AND message.mail_setting_id = {$mailSettingId}
                      AND party.party_type_id = {$fromPartyType}
                      AND party.email = {$fromEmail}
                      AND activity.activity_date_time BETWEEN {$referenceDate} - INTERVAL {$days} DAY
                                                          AND {$referenceDate} + INTERVAL {$days} DAY
                    ORDER BY activity.activity_date_time DESC
                    LIMIT 1
                  ) recent_sender_thread";
    }

    $headers = json_decode($params['headers'] ?? '', TRUE) ?? [];
    $autoSubmitted = (array) ($headers['Auto-Submitted'] ?? []);
    if (!empty($params['in_reply_to']) && in_array('auto-replied', $autoSubmitted)) {
      $inReplyTo = self::quote($params['in_reply_to']);
      $parts[] = "SELECT 4 AS priority, thread.id {$baseQuery}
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
