<?php

/**
 * DAOs provide an OOP-style facade for reading and writing database records.
 *
 * DAOs are a primary source for metadata in older versions of CiviCRM (<5.74)
 * and are required for some subsystems (such as APIv3).
 *
 * This stub provides compatibility. It is not intended to be modified in a
 * substantive way. Property annotations may be added, but are not required.
 * @property string $id
 * @property string $activity_id
 * @property string $mail_setting_id
 * @property string $mailutils_thread_id
 * @property string $subject
 * @property string $subject_normalized
 * @property string $message_id
 * @property string $in_reply_to
 * @property string $headers
 * @property string $body
 */
class CRM_Mailutils_DAO_MailutilsMessage extends CRM_Mailutils_DAO_Base {

  /**
   * Required by older versions of CiviCRM (<5.74).
   * @var string
   */
  public static $_tableName = 'civicrm_mailutils_message';

}
