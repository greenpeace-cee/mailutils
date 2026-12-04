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
 * @property string $mailutils_message_id
 * @property string $contact_id
 * @property string $party_type_id
 * @property string $name
 * @property string $email
 */
class CRM_Mailutils_DAO_MailutilsMessageParty extends CRM_Mailutils_DAO_Base {

  /**
   * Required by older versions of CiviCRM (<5.74).
   * @var string
   */
  public static $_tableName = 'civicrm_mailutils_message_party';

}
