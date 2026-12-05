<?php

namespace Civi\Mailutils\Test;

/**
 * Stand-in for ezcMailImapTransport, recording calls
 *
 * Implements the subset of methods mailutils uses. ImapTest verifies that the
 * real transport still provides them.
 */
class FakeImapTransport {

  /**
   * Messages per folder: folder => [message number => raw message]
   *
   * @var array
   */
  public array $folders = [];

  public array $calls = [];

  public ?string $selectedFolder = NULL;

  public bool $failOperations = FALSE;

  public function __construct(array $folders) {
    $this->folders = $folders;
  }

  public function listMailboxes($reference = '', $mailbox = '*') {
    $this->calls[] = ['listMailboxes'];
    return array_keys($this->folders);
  }

  public function selectMailbox($mailbox, $readOnly = FALSE) {
    $this->calls[] = ['selectMailbox', $mailbox];
    $this->selectedFolder = $mailbox;
  }

  public function searchMailbox($criteria = NULL) {
    $this->calls[] = ['searchMailbox', $criteria];
    preg_match('/^HEADER Message-ID "(.*)"$/', $criteria, $matches);
    $numbers = [];
    foreach ($this->folders[$this->selectedFolder] as $number => $raw) {
      if (isset($matches[1]) && str_contains($raw, '<' . $matches[1] . '>')) {
        $numbers[] = $number;
      }
    }
    return new class($numbers) {

      public function __construct(private array $numbers) {}

      public function getMessageNumbers() {
        return $this->numbers;
      }

    };
  }

  public function fetchByMessageNr($number, $deleteFromServer = FALSE) {
    $this->calls[] = ['fetchByMessageNr', $number];
    return new \ezcMailVariableSet($this->folders[$this->selectedFolder][$number]);
  }

  public function copyMessages($messages, $destination) {
    $this->calls[] = ['copyMessages', $messages, $destination];
    if ($this->failOperations) {
      return FALSE;
    }
    $this->folders[$destination][] = $this->folders[$this->selectedFolder][$messages];
    return TRUE;
  }

  public function delete($msgNum) {
    $this->calls[] = ['delete', $msgNum];
    return !$this->failOperations;
  }

  public function expunge() {
    $this->calls[] = ['expunge'];
    return TRUE;
  }

}
