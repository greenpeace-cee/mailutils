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
 * @property string $mail_setting_id
 * @property string $mailutils_template_id
 * @property string $smtp_server
 * @property string $smtp_port
 * @property string $smtp_username
 * @property string $smtp_password
 * @property string $support_case_category_id
 * @property string $from_email_address_id
 * @property string $advanced_config
 */
class CRM_Mailutils_DAO_MailutilsSetting extends CRM_Mailutils_DAO_Base {

  /**
   * Required by older versions of CiviCRM (<5.74).
   * @var string
   */
  public static $_tableName = 'civicrm_mailutils_setting';

}
