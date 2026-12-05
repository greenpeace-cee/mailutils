<?php

namespace Civi\Mailutils;

use Civi\Mailutils\Test\MailutilsTestCase;

/**
 * Test subject normalizer
 *
 * @group headless
 */
class SubjectNormalizerTest extends MailutilsTestCase {

  public static function subjectProvider(): array {
    return [
      ['Foo bar', 'Foo bar'],
      ['Re: Foo bar', 'Foo bar'],
      ['Re: Re: Foo bar', 'Foo bar'],
      ['Re:Re: Foo bar', 'Foo bar'],
      ['RE: Foo bar', 'Foo bar'],
      ['Re: Fwd: Foo bar baz', 'Foo bar baz'],
      ['AW: Fwd: Re: Foo bar', 'Foo bar'],
      ['AW: Fwd: Re: Foo bar Re: Baz', 'Foo bar Re: Baz'],
      ['WG: Foo bar', 'Foo bar'],
      ['[Re: Foo bar]', 'Foo bar'],
      ['Re:   Foo bar  ', 'Foo bar'],
      // current behaviour: prefixes are only matched at the very start, before trimming
      ['  Re: Foo bar', 'Re: Foo bar'],
      ['Re: ', ''],
      ['', ''],
      ['Reply to this', 'Reply to this'],
      ['Ölpreis: Re: Foo', 'Ölpreis: Re: Foo'],
    ];
  }

  /**
   * Test that the subject normalizer is stripping prefixes correctly
   *
   * @dataProvider subjectProvider
   */
  public function testSubjectNormalizer(string $raw, string $normalized): void {
    $this->assertEquals($normalized, SubjectNormalizer::normalize($raw));
  }

}
