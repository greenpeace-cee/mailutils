<?php

namespace Civi\Mailutils\Utils;

use Civi\Api4\MailutilsTemplate;
use Civi\Mailutils\Test\MailutilsTestCase;
use Civi\Mailutils\Upgrade\MailutilsTemplateUpgrade;

/**
 * Test string helpers, template message handling and template upgrades
 *
 * @group headless
 */
class HelperTest extends MailutilsTestCase {

  public static function smartCutProvider(): array {
    return [
      'short' => ['Short', 10, 'Short'],
      'exact' => ['1234567890', 10, '1234567890'],
      'cut (length includes ellipsis)' => ['12345678901', 10, '123456789…'],
      'multibyte' => ['ääääääääääää', 10, 'äääääääää…'],
      'html counts encoded' => ['<<<<', 10, '<<…'],
      'empty' => ['', 10, ''],
    ];
  }

  /**
   * @dataProvider smartCutProvider
   */
  public function testSmartCutString(string $input, int $length, string $expected): void {
    $this->assertEquals($expected, StringHelper::smartCutString($input, $length));
  }

  public function testIsValidUtf8Format(): void {
    $this->assertTrue(StringHelper::isValidUTF8Format('Grüße 💌'));
    $this->assertFalse(StringHelper::isValidUTF8Format("Bad \xff"));
    $this->assertFalse(StringHelper::isValidUTF8Format(''));
    $this->assertFalse(StringHelper::isValidUTF8Format(NULL));
  }

  public function testSearchAndReplace(): void {
    $this->assertEquals('a<br>b', StringHelper::searchAndReplace("a\r\nb", ["\n" => '<br>', "\r" => '']));
    $this->assertEquals('', StringHelper::searchAndReplace('', ['a' => 'b']));
    $this->assertEquals('', StringHelper::searchAndReplace('abc', []), 'Current behaviour: empty options return an empty string');
  }

  /**
   * Smarty code in templates is wrapped in escape words; the WYSIWYG editor
   * HTML-encodes it and adds markup, which must be undone
   */
  public function testPrepareToSaveMessage(): void {
    $start = \CRM_Mailutils_Utils_MessageHandler::START_SMARTY_ESCAPE_WORD;
    $end = \CRM_Mailutils_Utils_MessageHandler::END_SMARTY_ESCAPE_WORD;
    $message = "<p>Hello {$start}{if \$contact.first_name &amp;&amp; 1 &gt; 0}{\$contact.first_name}{/if}{$end} &amp; bye</p>";
    $this->assertEquals(
      "<p>Hello {$start}{if \$contact.first_name && 1 > 0}{\$contact.first_name}{/if}{$end} &amp; bye</p>",
      \CRM_Mailutils_Utils_MessageHandler::prepareToSaveMessage($message)
    );
    $this->assertEquals('', \CRM_Mailutils_Utils_MessageHandler::prepareToSaveMessage(''));
  }

  public function testPrepareToExecuteMessage(): void {
    $start = \CRM_Mailutils_Utils_MessageHandler::START_SMARTY_ESCAPE_WORD;
    $end = \CRM_Mailutils_Utils_MessageHandler::END_SMARTY_ESCAPE_WORD;
    // markup, newlines, &nbsp; and non-breaking spaces are removed, regular spaces are kept
    $message = "<p>Hello {$start}{if \$a}<br />\n{\$a}&nbsp;\u{00A0}</p><p>{/if}{$end} and bye</p>";
    $expected = '<p>Hello {if $a}{$a}{/if} and bye</p>';
    $this->assertEquals($expected, \CRM_Mailutils_Utils_MessageHandler::prepareToExecuteMessage($message));

    // API4 action used by supportcase
    $result = MailutilsTemplate::prepareToExecuteMessage(FALSE)
      ->setMessage($message)
      ->execute()
      ->single();
    $this->assertEquals(['preparedToExecuteMessage' => $expected], $result);
  }

  public function testTemplateUpgrade(): void {
    $categoryId = \CRM_Core_PseudoConstant::getKey('CRM_Mailutils_BAO_MailutilsTemplate', 'template_category_id', 'headers_and_footers');
    $id = MailutilsTemplate::create(FALSE)
      ->addValue('name', 'Upgrade test')
      ->addValue('template_category_id', $categoryId)
      ->addValue('message', "Line 1\r\nLine 2")
      ->execute()
      ->single()['id'];

    MailutilsTemplateUpgrade::updateMessages(["\n" => '<br>', "\r" => '']);

    $this->assertEquals(
      'Line 1<br>Line 2',
      MailutilsTemplate::get(FALSE)->addWhere('id', '=', $id)->execute()->single()['message']
    );
  }

}
