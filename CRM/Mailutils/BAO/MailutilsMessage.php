<?php

use Civi\Core\Event\PreEvent;
use Civi\Mailutils\SubjectNormalizer;

class CRM_Mailutils_BAO_MailutilsMessage extends CRM_Mailutils_DAO_MailutilsMessage implements \Civi\Core\HookInterface {

  /**
   * Derive the normalized subject and assign new messages to a thread
   *
   * @param \Civi\Core\Event\PreEvent $event
   */
  public static function self_hook_civicrm_pre(PreEvent $event): void {
    if (!in_array($event->action, ['create', 'edit'])) {
      return;
    }
    if (empty($event->params['subject_normalized']) && !empty($event->params['subject'])) {
      $event->params['subject_normalized'] = SubjectNormalizer::normalize($event->params['subject']);
    }
    if ($event->action === 'create' && empty($event->params['mailutils_thread_id'])) {
      $event->params['mailutils_thread_id'] = CRM_Mailutils_BAO_MailutilsThread::resolveThreadByMessage($event->params);
    }
  }

}
