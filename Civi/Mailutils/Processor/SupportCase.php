<?php

namespace Civi\Mailutils\Processor;

use Civi\Api4\Activity;
use Civi\Api4\ActivityContact;
use Civi\Api4\CaseActivity;
use Civi\Api4\MailutilsMessage;
use Civi\Mailutils\Utils\StringHelper;

class SupportCase {

  protected $activityId;
  protected $supportCaseCategoryId;

  public function __construct(int $activityId, int $supportCaseCategoryId) {
    $this->activityId = $activityId;
    $this->supportCaseCategoryId = $supportCaseCategoryId;
  }

  public function process() {
    $activity = Activity::get(FALSE)
      ->addWhere('id', '=', $this->activityId)
      ->addChain('contact', ActivityContact::get(FALSE)
        ->addWhere('record_type_id', '=', 2)
        ->addWhere('activity_id', '=', '$id'),
        0)
      ->addChain('message', MailutilsMessage::get(FALSE)
        ->addWhere('activity_id', '=', '$id'),
        0)
      ->execute()
      ->first();
    $case_id = $this->getSupportCaseForThread($activity['message']['mailutils_thread_id']);
    if (empty($case_id)) {
      // this is a new thread, create a case
      $categoryField = \CRM_Core_BAO_CustomField::getShortNameFromLongName(\CRM_Supportcase_Install_Entity_CustomGroup::CASE_DETAILS . '.category');

      $case = civicrm_api3('Case', 'create', [
        'contact_id'   => $activity['contact']['contact_id'],
        'case_type_id' => 'support_case',
        'subject'      => $this->getCaseSubject($activity['subject']),
        'start_date'   => $activity['activity_date_time'],
        'status_id'    => 'Open',
        $categoryField => $this->supportCaseCategoryId,
        'medium_id'    => \CRM_Core_PseudoConstant::getKey('CRM_Activity_BAO_Activity', 'medium_id', 'email'),
      ]);
      $case_id = $case['id'];
    }
    else {
      // re-open case
      civicrm_api3('Case', 'create', [
        'id' => $case_id,
        'status_id'    => 'Open',
        'track_status_change' => TRUE,
      ]);
    }
    // the activity may already be filed on the case, e.g. by core for
    // subjects containing "[case #<id>]"
    CaseActivity::save(FALSE)
      ->addRecord(['case_id' => $case_id, 'activity_id' => $this->activityId])
      ->setMatch(['case_id', 'activity_id'])
      ->execute();
    return $case_id;
  }

  /**
   * Get case subject based on the email subject
   *
   * Case subject only allows 128 characters, cut off with ellipsis if length is
   * exceeded
   *
   * @param string|null $subject
   *
   * @return string
   */
  public static function getCaseSubject($subject): string {
    if (empty($subject)) {
      return '(no subject)';
    }
    return StringHelper::smartCutString($subject, 128);
  }

  /**
   * Get the most recent case an email in this thread was filed on
   *
   * Trashed cases and cases where all clients are trashed are ignored, so
   * replies to such threads start a new case.
   *
   * @param int $threadId
   *
   * @return int|null
   */
  private static function getSupportCaseForThread($threadId) {
    return \CRM_Core_DAO::singleValueQuery(
      "SELECT   case_activity.case_id AS case_id
        FROM     civicrm_mailutils_message message
        JOIN     civicrm_activity activity ON activity.id = message.activity_id
        JOIN     civicrm_case_activity case_activity ON case_activity.activity_id = activity.id
        JOIN     civicrm_case ON civicrm_case.id = case_activity.case_id
        WHERE    message.mailutils_thread_id = %1
          AND    civicrm_case.is_deleted = 0
          AND    EXISTS (
                   SELECT 1
                   FROM   civicrm_case_contact case_contact
                   JOIN   civicrm_contact contact ON contact.id = case_contact.contact_id
                   WHERE  case_contact.case_id = civicrm_case.id
                     AND  contact.is_deleted = 0
                 )
        ORDER BY activity.activity_date_time DESC
        LIMIT 1",
    [1 => [$threadId, 'Integer']]);
  }

}
