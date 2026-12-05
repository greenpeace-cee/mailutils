<?php

namespace Civi\Mailutils\Test;

use Civi\Api4\MailSettings;
use Civi\Api4\MailutilsSetting;
use Civi\Api4\SiteEmailAddress;

/**
 * A local (Localdir) mail account with mailutils settings, backed by a
 * temporary directory
 */
class Mailbox {

  public int $mailSettingId;

  public ?int $mailutilsSettingId = NULL;

  public string $dir;

  private int $counter = 0;

  /**
   * @param array $mailSettings
   *   MailSettings values, overriding the defaults
   * @param array|null $mailutilsSettings
   *   MailutilsSetting values, overriding the defaults. NULL to skip creating
   *   mailutils settings for this account.
   */
  public function __construct(array $mailSettings = [], ?array $mailutilsSettings = []) {
    $this->dir = sys_get_temp_dir() . '/mailutils-test-' . bin2hex(random_bytes(6));
    mkdir($this->dir, 0700, TRUE);

    $domainId = \CRM_Core_Config::domainID();
    $this->mailSettingId = MailSettings::create(FALSE)
      ->setValues($mailSettings + [
        'name' => 'mailutils-test-' . basename($this->dir),
        'domain_id' => $domainId,
        'protocol:name' => 'Localdir',
        'source' => $this->dir,
        'is_default' => FALSE,
        'activity_type_id:name' => 'Inbound Email',
        'activity_status' => 'Completed',
        'activity_source' => 'from',
        'activity_targets' => 'to,cc,bcc',
        'activity_assignees' => 'from',
        'is_non_case_email_skipped' => FALSE,
        'is_contact_creation_disabled_if_no_match' => FALSE,
      ])
      ->execute()
      ->single()['id'];

    if (!is_null($mailutilsSettings)) {
      $this->mailutilsSettingId = MailutilsSetting::create(FALSE)
        ->setValues($mailutilsSettings + [
          'mail_setting_id' => $this->mailSettingId,
          'from_email_address_id' => self::getDefaultSiteEmailAddressId(),
          'smtp_server' => 'smtp.mailutils.test',
          'smtp_port' => 465,
          'smtp_username' => 'user',
          'smtp_password' => 'secret',
        ])
        ->execute()
        ->single()['id'];
    }
  }

  /**
   * Put a message into the mailbox
   *
   * @param \Civi\Mailutils\Test\EmailBuilder|string $email
   */
  public function deliver($email): void {
    $this->counter++;
    file_put_contents(sprintf('%s/%04d.eml', $this->dir, $this->counter), (string) $email);
  }

  /**
   * Deliver a message and process all mail accounts
   *
   * @param \Civi\Mailutils\Test\EmailBuilder|string $email
   */
  public function receive($email): void {
    $this->deliver($email);
    self::fetchAll();
  }

  /**
   * Run Job.fetch_activities, which processes all mail accounts
   */
  public static function fetchAll(): array {
    return civicrm_api3('Job', 'fetch_activities');
  }

  public function cleanup(): void {
    \CRM_Utils_File::cleanDir($this->dir, TRUE, FALSE);
  }

  private static function getDefaultSiteEmailAddressId(): int {
    return SiteEmailAddress::get(FALSE)
      ->addSelect('id')
      ->addWhere('domain_id', '=', 'current_domain')
      ->addWhere('is_default', '=', TRUE)
      ->execute()
      ->first()['id'];
  }

}
