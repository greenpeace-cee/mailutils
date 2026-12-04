<?php

namespace Civi\Mailutils;

use Civi\Api4;
use Civi\Api4\MailutilsEmailActivity;
use Civi\Mailutils\Test\EmailBuilder;
use Civi\Mailutils\Test\MailutilsTestCase;
use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;

/**
 * Test display of email activities: the MailutilsEmailActivity API, the
 * renderer and its use in core (and fastactivity) forms via buildForm
 *
 * The buildForm hooks depend on template variables and form elements of core
 * forms, which change between core versions.
 *
 * @group headless
 */
class EmailDisplayTest extends MailutilsTestCase {

  use FormTrait;

  /**
   * Receive an email (by default one with names for all parties and
   * script injection attempts) and return its MailutilsMessage
   */
  private function receiveEmail(?EmailBuilder $email = NULL): array {
    $email ??= EmailBuilder::create()
      ->from('"Sender <script>alert(1)</script>" <sender@example.org>')
      ->to('"Recipient" <recipient@example.com>')
      ->cc('"Cc Two" <cc.two@example.org>')
      ->bcc('"Hidden" <hidden@example.com>')
      ->subject('Re: Display <test> & more')
      ->text("Line one\nLine two <script>alert(2)</script>");
    $this->createMailbox()->receive($email);
    return $this->getMessage($email->getMessageId());
  }

  private function render(array $message): ?string {
    return \CRM_Mailutils_Utils_MessageRenderer::render($message['activity_id']);
  }

  /**
   * Uses multiple To recipients and parties without names
   */
  public function testEmailActivityApi(): void {
    $this->createContact('cc.one@example.org', ['first_name' => 'Cc', 'last_name' => 'One']);
    $message = $this->receiveEmail(EmailBuilder::create()
      ->from('"Sender <script>alert(1)</script>" <sender@example.org>')
      ->to('"First Recipient" <first@example.com>', 'second@example.com')
      ->cc('"Cc One" <cc.one@example.org>', 'cc.two@example.org')
      ->bcc('hidden@example.com')
      ->subject('Re: Display <test> & more')
      ->text("Line one\nLine two <script>alert(2)</script>"));

    $email = MailutilsEmailActivity::get(FALSE)
      ->addWhere('id', '=', $message['activity_id'])
      ->execute()
      ->single();

    $this->assertEquals($message['activity_id'], $email['id']);
    $this->assertEquals('Sender <script>alert(1)</script> <sender@example.org>', $email['from']);
    $this->assertEquals('First Recipient <first@example.com>, second@example.com', $email['to']);
    $this->assertEquals(['Cc One <cc.one@example.org>', 'cc.two@example.org'], $email['cc']);
    $this->assertEquals(['hidden@example.com'], $email['bcc']);
    $this->assertEquals('Re: Display <test> & more', $email['subject']);
    $this->assertEquals($message['activity_id.activity_date_time'], $email['date']);
    $this->assertEquals("Line one\nLine two <script>alert(2)</script>", trim($email['body']));
  }

  public function testRendererWithoutSubject(): void {
    $html = $this->render($this->receiveEmail(EmailBuilder::create()->header('Subject', NULL)));
    $this->assertStringContainsString('class="emailActivityDetails"', $html);
  }

  public function testEmailActivityApiIgnoresOtherActivities(): void {
    $activityId = Api4\Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Meeting')
      ->addValue('source_contact_id', $this->createContact('meeting@example.org'))
      ->execute()
      ->single()['id'];
    $this->assertCount(0, MailutilsEmailActivity::get(FALSE)->addWhere('id', '=', $activityId)->execute());
    $this->assertNull(\CRM_Mailutils_Utils_MessageRenderer::render($activityId));
  }

  public function testRenderer(): void {
    $html = $this->render($this->receiveEmail());

    $this->assertStringContainsString('class="emailActivityDetails"', $html);
    $this->assertStringContainsString('sender@example.org', $html);
    $this->assertStringContainsString('Re: Display &lt;test&gt; &amp; more', $html);
    $this->assertStringContainsString('cc.two@example.org', $html);
    $this->assertStringContainsString('hidden@example.com', $html);
    $this->assertStringContainsString("Line one<br />\nLine two", $html);
    $this->assertStringNotContainsString('<script', $html, 'Rendered email must not contain scripts');
  }

  /**
   * FormWrapper does not expose the form object
   */
  private function getWrappedForm(FormWrapper $wrapper): \CRM_Core_Form {
    return \Closure::bind(fn() => $this->form, $wrapper, FormWrapper::class)();
  }

  private function getDetailsElementValue(FormWrapper $wrapper) {
    return $this->getWrappedForm($wrapper)->getElement('details')->getValue();
  }

  public function testActivityViewForm(): void {
    $message = $this->receiveEmail();
    $form = $this->getTestForm('CRM_Activity_Form_ActivityView', [], [
      'id' => $message['activity_id'],
      'action' => 'view',
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $this->assertEquals($this->render($message), $form->getTemplateVariable('values')['details']);
  }

  public function testActivityEditForm(): void {
    $message = $this->receiveEmail();
    $activityId = $message['activity_id'];
    $form = $this->getTestForm('CRM_Activity_Form_Activity', [], [
      'id' => $activityId,
      'action' => 'update',
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $this->assertEquals($this->render($message), $this->getDetailsElementValue($form));
  }

  public static function activityFormWithoutDetailsProvider(): array {
    return [
      'delete' => ['CRM_Activity_Form_Activity', 'delete'],
      'restore' => ['CRM_Activity_Form_Activity', 'renew'],
      'delete case activity' => ['CRM_Case_Form_Activity', 'delete'],
    ];
  }

  /**
   * Activity forms for deleting or restoring have no details element
   *
   * @dataProvider activityFormWithoutDetailsProvider
   */
  public function testActivityFormWithoutDetails(string $formClass, string $action): void {
    $message = $this->receiveEmail();
    $urlParameters = ['id' => $message['activity_id'], 'action' => $action, 'reset' => 1];
    if ($formClass === 'CRM_Case_Form_Activity') {
      [$urlParameters['caseid'], $urlParameters['cid']] = $this->fileOnCase($message['activity_id']);
    }
    $form = $this->getTestForm($formClass, [], $urlParameters)->processForm(FormWrapper::BUILT);
    $this->assertFalse($this->getWrappedForm($form)->elementExists('details'));
  }

  /**
   * The hook must not interfere with forms for new activities
   */
  public function testActivityAddForm(): void {
    $contactId = $this->createContact('add.form@example.org');
    $form = $this->getTestForm('CRM_Activity_Form_Activity', [], [
      'action' => 'add',
      'atype' => \CRM_Core_PseudoConstant::getKey('CRM_Activity_BAO_Activity', 'activity_type_id', 'Meeting'),
      'cid' => $contactId,
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $this->assertEmpty($this->getDetailsElementValue($form));
  }

  private function fileOnCase(int $activityId): array {
    Api4\CaseType::create(FALSE)
      ->addValue('name', 'display_test')
      ->addValue('title', 'Display Test')
      ->addValue('definition', [])
      ->execute();
    $clientId = $this->createContact('case.client@example.org');
    $caseId = Api4\CiviCase::create(FALSE)
      ->addValue('case_type_id:name', 'display_test')
      ->addValue('contact_id', [$clientId])
      ->addValue('creator_id', $clientId)
      ->addValue('status_id:name', 'Open')
      ->execute()
      ->single()['id'];
    Api4\CaseActivity::create(FALSE)
      ->addValue('case_id', $caseId)
      ->addValue('activity_id', $activityId)
      ->execute();
    return [$caseId, $clientId];
  }

  public function testCaseActivityViewForm(): void {
    $message = $this->receiveEmail();
    $activityId = $message['activity_id'];
    [$caseId, $clientId] = $this->fileOnCase($activityId);
    $form = $this->getTestForm('CRM_Case_Form_ActivityView', [], [
      'aid' => $activityId,
      'cid' => $clientId,
      'caseID' => $caseId,
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $details = array_values(array_filter(
      $form->getTemplateVariable('report')['fields'],
      fn($field) => $field['name'] === 'Details'
    ));
    $this->assertCount(1, $details);
    $this->assertEquals($this->render($message), $details[0]['value']);
  }

  public function testCaseActivityEditForm(): void {
    $message = $this->receiveEmail();
    $activityId = $message['activity_id'];
    [$caseId, $clientId] = $this->fileOnCase($activityId);
    $form = $this->getTestForm('CRM_Case_Form_Activity', [], [
      'id' => $activityId,
      'caseid' => $caseId,
      'cid' => $clientId,
      'action' => 'update',
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $this->assertEquals($this->render($message), $this->getDetailsElementValue($form));
  }

  public function testFastactivityViewForm(): void {
    $this->requireExtension('de.systopia.fastactivity');
    $message = $this->receiveEmail();
    $activityId = $message['activity_id'];
    $form = $this->getTestForm('CRM_Fastactivity_Form_View', [], [
      'id' => $activityId,
      'cid' => $this->createContact('viewer@example.org'),
      'action' => 'view',
      'reset' => 1,
    ])->processForm(FormWrapper::BUILT);
    $this->assertEquals($this->render($message), $form->getTemplateVariable('activity')['details']);
  }

}
