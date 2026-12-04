<?php

namespace Civi\Api4\Action\MailutilsMessage;

use Civi\Api4\Activity;
use Civi\Api4\EntityFile;
use Civi\Api4\Generic\Result;
use Civi\Api4\MailutilsMessage;
use Civi\Mailutils\MessageParser;
use Civi\Mailutils\SubjectNormalizer;

/**
 * Send a message
 *
 * @method $this setMessaegId(int $cid) Set MailutilsMessage ID  (required)
 * @method int getMessageId() Get MailutilsMessage ID
 */
class Send extends \Civi\Api4\Generic\AbstractAction {

  /**
   * ID of MailutilsMessage
   *
   * @var int
   * @required
   */
  protected $messageId;

  /**
   * @param \Civi\Api4\Generic\Result $result
   *
   * @throws \API_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public function _run(Result $result) {
    $message = $this->getMessage();
    $this->validateMessage($message);

    $options = new \ezcMailComposerOptions();
    $options->stripBccHeader = TRUE;
    $options->automaticImageInclude = FALSE;

    $mail = new \ezcMailComposer($options);
    $charset = 'utf-8';
    $mail->charset = $charset;
    $mail->subjectCharset = $charset;
    $mail->subject = $message['subject'];
    $mail->messageId = '<' . $message['message_id'] . '>';

    foreach ($message['mailutils_message_parties'] as $messageParty) {
      switch ($messageParty['party_type_id:name']) {
        case 'from':
          $mail->from = new \ezcMailAddress($messageParty['email'], $messageParty['name'], $charset);
          break;

        case 'to':
          $mail->addTo(new \ezcMailAddress($messageParty['email'], $messageParty['name'], $charset));
          break;

        case 'cc':
          $mail->addCc(new \ezcMailAddress($messageParty['email'], $messageParty['name'], $charset));
          break;

        case 'bcc':
          $mail->addBcc(new \ezcMailAddress($messageParty['email'], $messageParty['name'], $charset));
          break;
      }
    }

    if (!empty($message['in_reply_to'])) {
      // message IDs are stored without angle brackets
      $mail->setHeader('In-Reply-To', '<' . $message['in_reply_to'] . '>', $charset);
    }
    $headers = json_decode($message['headers'], TRUE);
    foreach ($headers as $name => $value) {
      $mail->setHeader($name, $value, $charset);
    }

    $body = json_decode($message['body'], TRUE);
    $mail->htmlText = $body['html'];
    $mail->plainText = $body['text'] ?? '';

    $this->addAttachments($mail, $message['activity_id']);

    $mail->build();

    if (defined('CIVICRM_MAIL_LOG') && !defined('CIVICRM_MAIL_LOG_AND_SEND')) {
      // generate the message like the transport would when sending
      $mail->generate();
      \Civi::log()->debug(
        'Simulating sending of MailutilsMessage ID=' . $message['id'],
        [
          'headers' => $mail->headers->getCaseSensitiveArray(),
          'body' => MessageParser::getBody($mail),
          'attachments' => self::getAttachments($mail),
        ]
      );
    }
    else {
      $options = new \ezcMailSmtpTransportOptions();
      $options->connectionType = \ezcMailSmtpTransport::CONNECTION_TLS;
      $transport = new \ezcMailSmtpTransport(
        $message['mailutils_setting.smtp_server'],
        $message['mailutils_setting.smtp_username'],
        $message['mailutils_setting.smtp_password'],
        $message['mailutils_setting.smtp_port'],
        $options
      );
      try {
        $transport->send($mail);
      }
      catch (\Exception $e) {
        \Civi::log()->error('Error sending MailutilsMessage ID=' . $message['id'] . ': ' . $e->getMessage());
        throw $e;
      }
    }
    // headers of the message and its parts are only generated when sending.
    // Update message and activity together: a message that is still a draft
    // must not have the headers of the sent message, or a retry would reuse them
    \CRM_Core_Transaction::create()->run(function () use ($mail, $message) {
      MailutilsMessage::update(FALSE)
        ->addWhere('id', '=', $message['id'])
        ->addValue('body', json_encode(MessageParser::getBody($mail)))
        ->addValue('headers', json_encode($mail->headers->getCaseSensitiveArray()))
        ->execute();

      $emptyAttachments = [];
      Activity::update(FALSE)
        ->addWhere('id', '=', $message['activity.id'])
        ->addValue('status_id:name', 'Completed')
        ->addValue('details', \CRM_Utils_Mail_Incoming::formatMailPart($mail->body, $emptyAttachments))
        ->execute();
    });

    $result[] = ['message_status' => 'sent'];
  }

  /**
   * Attach the files of the activity to the mail
   */
  private function addAttachments(\ezcMailComposer $mail, int $activityId): void {
    $files = EntityFile::get(FALSE)
      ->addSelect('file_id', 'file_id.uri', 'file_id.mime_type')
      ->addWhere('entity_table', '=', 'civicrm_activity')
      ->addWhere('entity_id', '=', $activityId)
      ->execute();
    foreach ($files as $file) {
      // files are stored with a hash in their name; send the original name
      $name = \CRM_Utils_File::cleanFileName($file['file_id.uri']);
      [$contentType, $mimeType] = array_pad(explode('/', $file['file_id.mime_type'] ?? '', 2), 2, NULL);
      $mail->addFileAttachment(
        self::getFilePath($file['file_id'], $file['file_id.uri']),
        $contentType ?: NULL,
        $mimeType,
        new \ezcMailContentDispositionHeader('attachment', $name)
      );
    }
  }

  /**
   * Name and MIME type of the attachments of a built mail
   */
  private static function getAttachments(\ezcMail $mail): array {
    $attachments = [];
    $parts = $mail->body instanceof \ezcMailMultipart ? $mail->body->getParts() : [$mail->body];
    foreach ($parts as $part) {
      if ($part instanceof \ezcMailFile) {
        $attachments[] = [
          'name' => $part->contentDisposition->fileName,
          'mime_type' => "{$part->contentType}/{$part->mimeType}",
        ];
      }
    }
    return $attachments;
  }

  private static function getFilePath(int $fileId, string $uri): string {
    if (method_exists(\CRM_Core_BAO_File::class, 'getFilePath')) {
      // also handles public files
      return \CRM_Core_BAO_File::getFilePath(['id' => $fileId, 'uri' => $uri]);
    }
    return \CRM_Core_Config::singleton()->customFileUploadDir . $uri;
  }

  private function getMessage() {
    return MailutilsMessage::get(FALSE)
      ->addSelect('*', 'mail_settings.*', 'mailutils_setting.*', 'activity.*')
      ->setJoin([
        ['MailSettings AS mail_settings', 'LEFT', NULL, ['mail_setting_id', '=', 'mail_settings.id']],
        ['MailutilsSetting AS mailutils_setting', 'INNER', NULL, ['mail_setting_id', '=', 'mailutils_setting.mail_setting_id']],
        ['Activity AS activity', 'LEFT', NULL, ['activity_id', '=', 'activity.id']],
      ])
      ->addChain('mailutils_message_parties', \Civi\Api4\MailutilsMessageParty::get(FALSE)
        ->addSelect('*', 'party_type_id:name')
        ->addWhere('mailutils_message_id', '=', '$id')
      )
      ->addWhere('id', '=', $this->messageId)
      ->execute()
      ->first();
  }

  private function validateMessage($message) {
    $draftStatus = \CRM_Core_PseudoConstant::getKey('CRM_Activity_BAO_Activity', 'status_id', 'Draft');

    if ($message['activity.status_id'] != $draftStatus) {
      throw new \API_Exception(
        'Cannot send message when activity status is not "Draft".',
        3001
      );
    }

    if (empty($message['mail_setting_id'])) {
      throw new \API_Exception(
        'Cannot fetch SMTP settings without mail_setting_id. (Patch to add global SMTP support welcome!)',
        3002
      );
    }

    if (empty($message['subject'])) {
      throw new \API_Exception('Subject is required field.', 3003);
    }

    if (empty(SubjectNormalizer::normalize($message['subject']))) {
      throw new \API_Exception('Subject is required field.', 3003);
    }

    $body = json_decode($message['body'], TRUE);
    if (empty($body['html'])) {
      throw new \API_Exception('Cannot read email body', 3005);
    }

    if (!empty($message['mailutils_message_parties'])) {
      $isFromEmailsExist = false;
      $isToEmailsExist = false;

      foreach ($message['mailutils_message_parties'] as $email) {
        if ($email['party_type_id:name'] === 'to') {
          $isToEmailsExist = true;
        }
        if ($email['party_type_id:name'] === 'from') {
          $isFromEmailsExist = true;
        }
      }

      if (!$isFromEmailsExist) {
        throw new \API_Exception('"From email" is required field.', 3007);
      }

      if (!$isToEmailsExist) {
        throw new \API_Exception('"To email" is required field.', 3008);
      }
    } else {
      throw new \API_Exception('Cannot find "To" and "From" emails.', 3006);
    }
  }

}
