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
    // truncation itself is covered by HelperTest::testSmartCutString
    return [
      ['Foo bar', 'Foo bar'],
      ['Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Enim ad', 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Eni…'],
      ['', '(no subject)'],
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
