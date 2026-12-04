<?php

namespace Civi\Mailutils\Processor;

use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test case subject cutter
 *
 * @group headless
 */
class SupportCaseSubjectTest extends MailutilsTestCase {

  public static function subjectProvider(): array {
    return [
      ['Foo bar', 'Foo bar'],
      ['Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Enim', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Enim'],
      ['Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Eni💩', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Eni💩'],
      ['Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut 💩 labore et dolore magna aliqua. Enim', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut 💩 labore et dolore magna aliqua. E…'],
      ['Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Enim ad', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Eni…'],
      ['', '(no subject)'],
      ['Lorem <> ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Enim', 'Lorem <> ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna al…'],
    ];
  }

  /**
   * Test that the case subject generator cuts subjects correctly
   *
   * @dataProvider subjectProvider
   */
  public function testCaseSubject(string $raw, string $cut): void {
    $this->assertEquals($cut, SupportCase::getCaseSubject($raw));
  }

}
