<?php

namespace Civi\Mailutils\Integration;

use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test SQL Task post-processing of inbound mail
 * (advanced_config.postprocessor.sqltasks)
 *
 * Covers the integration with sqltasks' Sqltask.execute API (async mode).
 *
 * @group headless
 */
class SqlTaskPostprocessorTest extends MailutilsTestCase {

  public function setUp(): void {
    parent::setUp();
    $this->requireExtension('de.systopia.sqltasks');
  }

  private function createTask(string $name): int {
    $task = new \CRM_Sqltasks_BAO_SqlTask();
    $task->updateAttributes([
      'name' => $name,
      'description' => 'mailutils postprocessor test',
      'category' => 'mailutils',
      'scheduled' => 'always',
      'parallel_exec' => 0,
      'input_required' => 1,
      'config' => [
        'version' => 2,
        'actions' => [
          [
            'type' => 'CRM_Sqltasks_Action_RunSQL',
            'script' => 'SELECT 1',
            'enabled' => TRUE,
          ],
        ],
      ],
    ]);
    return $task->id;
  }

  public function testPostprocessorTasksAreQueued(): void {
    $firstTaskId = $this->createTask('mailutils_postprocessor_1');
    $secondTaskId = $this->createTask('mailutils_postprocessor_2');
    $mailbox = $this->createMailbox([], [
      'advanced_config' => ['postprocessor' => ['sqltasks' => [$firstTaskId, $secondTaskId]]],
    ]);
    $email = EmailBuilder::create();
    $mailbox->receive($email);
    $message = $this->getMessage($email->getMessageId());

    foreach ([$firstTaskId, $secondTaskId] as $taskId) {
      $executions = \Civi\Api4\SqltasksExecution::get(FALSE)
        ->addWhere('sqltask_id', '=', $taskId)
        ->execute();
      $this->assertCount(1, $executions, "Task {$taskId} should have been enqueued once");
      $this->assertEquals(
        [
          'type' => 'postprocessor',
          'activity_id' => $message['activity_id'],
          'support_case_category_id' => NULL,
          'case_id' => NULL,
        ],
        json_decode($executions->first()['input'], TRUE)
      );
    }
  }

  /**
   * Test that a failing task does not affect processing of the message
   */
  public function testInvalidTaskIsLogged(): void {
    $log = $this->captureLog();
    $mailbox = $this->createMailbox([], [
      'advanced_config' => ['postprocessor' => ['sqltasks' => [999999]]],
    ]);
    $email = EmailBuilder::create();
    $mailbox->receive($email);
    $this->assertNotNull($this->getMessage($email->getMessageId()));
    // core logs the failed API request, mailutils which task failed
    $errors = $log->getMessages('error');
    $this->assertCount(1, preg_grep('/^Error executing post-processor SQL Task 999999/', $errors));
    $this->assertCount(0, preg_grep('/^Error processing mailutils activity/', $errors), 'Processing should continue');
  }

}
