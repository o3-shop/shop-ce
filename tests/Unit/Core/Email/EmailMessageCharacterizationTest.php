<?php

declare(strict_types=1);
/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

namespace OxidEsales\EshopCommunity\Tests\Unit\Core\Email;

use OxidEsales\Eshop\Application\Model\Shop;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\Email;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\UtilsObject;
use OxidEsales\EshopCommunity\Internal\Framework\Templating\TemplateRendererInterface;
use OxidEsales\EshopCommunity\Tests\Unit\Core\Email\Fixtures\RecordingSmtp;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Pins the messages Core\Email hands to the mail transports a shop uses, SMTP and mail().
 *
 * The SMTP tests run the real PHPMailer::send(), smtpSend() and the SMTP commands from MAIL FROM
 * on; the socket and the connection handshake (connect, EHLO, STARTTLS, AUTH) are replaced
 * (Fixtures/RecordingSmtp), so the snapshot holds the bytes a server would get after EHLO. The
 * mail() test runs in a child process, because mail() reads sendmail_path, which can only be
 * set at PHP start; there a script stands in for sendmail and records what PHP hands it. It
 * runs on PHP 8 only: on PHP 7 PHPMailer writes other line endings for mail(). The normalized
 * result is compared with a snapshot, so a PHPMailer upgrade that changes what a shop sends
 * shows up here as a diff. Text parts are decoded from base64 so that the diff is readable.
 *
 * The snapshots were first recorded with PHPMailer 6.6.3, the version the 1.7 metapackage
 * shipped, and re-recorded with 7.5.0 (o3-shop/o3-shop#305). 7.4.1 and 7.5.0 send the same
 * messages; compared with 6.6.3 they differ only in:
 * - multipart messages no longer start with "This is a multi-part message in MIME format.";
 * - the error texts are worded slightly differently;
 * - the language is static: a language one mailer sets applies to every mailer in the request
 *   (testErrorMessageLanguageAfterAnotherMailerWasCreated pins that it survives a new Email);
 * - with mail(), To and Reply-To lines longer than 998 characters are folded; 6.6.3 sent them
 *   as one line, over the limit of RFC 5322.
 * The SMTP commands, the other headers, the body encoding, the line endings and the -f argument
 * PHPMailer passes to sendmail are unchanged.
 *
 * CI installs the newest PHPMailer the constraint allows, so a red result after a PHPMailer
 * release means its output changed: review the diff, then re-record.
 *
 * To re-record, run with O3_UPDATE_EMAIL_SNAPSHOTS=1 and review the diff.
 */
final class EmailMessageCharacterizationTest extends \OxidTestCase
{
    private const SNAPSHOT_DIR = __DIR__ . '/Snapshots/';
    private const FIXTURE_DIR = __DIR__ . '/Fixtures/';

    private const HTML_BODY = '<html><body><h1>Willkommen, Jürgen!</h1>'
        . '<p>Ihr Konto bei Müller &amp; Söhne ist bereit. Preise in €, Größen in cm.</p></body></html>';
    private const PLAIN_BODY = "Willkommen, Jürgen!\n\nIhr Konto bei Müller & Söhne ist bereit. Preise in €, Größen in cm.\n";

    /** @var string */
    private $captureFile;

    /** @var string */
    private $attachmentDirectory;

    /** @var Shop */
    private $shop;

    /** @var RecordingSmtp */
    private $smtp;

    /** @var string|null file whose bytes an image part of the message must contain */
    private $expectedImage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureFile = tempnam(sys_get_temp_dir(), 'o3mail');
        $this->attachmentDirectory = $this->captureFile . '-attachments';
        $this->smtp = new RecordingSmtp();
        $this->expectedImage = null;

        $this->shop = oxNew(Shop::class);
        $this->shop->load($this->getConfig()->getShopId());
        $this->shop->oxshops__oxname = new Field('Müller & Söhne Shop', Field::T_RAW);
        $this->shop->oxshops__oxorderemail = new Field('order@example.com', Field::T_RAW);
        $this->shop->oxshops__oxowneremail = new Field('owner@example.com', Field::T_RAW);
        $this->shop->oxshops__oxinfoemail = new Field('info@example.com', Field::T_RAW);
        $this->shop->oxshops__oxregistersubject = new Field('Willkommen bei Müller & Söhne', Field::T_RAW);
        $this->shop->oxshops__oxsmtp = new Field('', Field::T_RAW);
        $this->shop->oxshops__oxsmtpuser = new Field('', Field::T_RAW);
    }

    protected function tearDown(): void
    {
        // PHPMailer 7 keeps the language in a static property, so reset it for the next test.
        (new PHPMailer())->setLanguage('en');
        @unlink($this->captureFile);
        @unlink($this->captureFile . '.args');
        @unlink($this->captureFile . '.err');
        @unlink($this->attachmentDirectory . '/Sicherung Jänner.sql');
        @rmdir($this->attachmentDirectory);

        parent::tearDown();
    }

    public function testRegisterMailWithHtmlAndPlainTextPart(): void
    {
        $user = oxNew(User::class);
        $user->oxuser__oxusername = new Field('kunde@example.com', Field::T_RAW);
        $user->oxuser__oxfname = new Field('Jürgen', Field::T_RAW);
        $user->oxuser__oxlname = new Field("O'Brien-Müller", Field::T_RAW);

        $this->assertTrue($this->createEmail()->sendRegisterEmail($user));
        $this->assertSmtpMessageMatchesSnapshot('register-html-and-plain');
    }

    public function testContactMailWithUtf8SubjectAndLongLine(): void
    {
        $message = '<p>Grüße aus Köln. ' . str_repeat('Ein sehr langer Satz ohne Umbruch, ', 40) . 'Ende.</p>';

        $this->assertTrue(
            $this->createEmail()->sendContactMail('kunde@example.com', 'Anfrage zu Größe & Farbe – bitte um Rückruf', $message)
        );
        $this->assertSmtpMessageMatchesSnapshot('contact-utf8-long-line');
    }

    public function testPlainTextMailToSeveralRecipients(): void
    {
        $this->assertTrue(
            $this->createEmail()->sendEmail(
                ['eins@example.com', 'zwei@example.com'],
                'Lagerbestand niedrig',
                "Artikel 4711 hat nur noch 2 Stück.\nBitte nachbestellen."
            )
        );
        $this->assertSmtpMessageMatchesSnapshot('plain-several-recipients');
    }

    public function testBackupMailWithAttachment(): void
    {
        mkdir($this->attachmentDirectory);
        file_put_contents($this->attachmentDirectory . '/Sicherung Jänner.sql', "-- O3-Shop backup\nSELECT 1;\n");
        $status = [];
        $errors = [];

        $sent = $this->createEmail()->sendBackupMail(
            ['Sicherung Jänner.sql'],
            $this->attachmentDirectory,
            'admin@example.com',
            'Datensicherung',
            'Die Sicherung liegt im Anhang.',
            $status,
            $errors
        );

        $this->assertTrue($sent);
        $this->assertSame([], $errors);
        $this->assertSmtpMessageMatchesSnapshot('backup-attachment');
    }

    public function testHtmlMailWithInlineImage(): void
    {
        $config = $this->getConfig();
        $this->expectedImage = $config->getImageDir() . 'logo_email.png';
        $this->assertFileExists($this->expectedImage, 'The inline image test needs the theme logo.');

        $email = $this->createEmail();
        $email->setUseInlineImages(true);
        $message = '<p>Unser Logo:</p><img src="' . $config->getImageUrl() . 'logo_email.png" alt="Logo">';

        $this->assertTrue($email->sendContactMail('kunde@example.com', 'Mit Bild', $message));
        $this->assertSmtpMessageMatchesSnapshot('html-inline-image');
    }

    public function testLineBreaksInHeaderValuesDoNotCreateHeaders(): void
    {
        $this->shop->oxshops__oxname = new Field("Shop\r\nBcc: from-name@example.com", Field::T_RAW);

        $this->assertTrue(
            $this->createEmail()->sendContactMail(
                'kunde@example.com',
                "Hallo\r\nBcc: subject@example.com",
                '<p>Text</p>'
            )
        );
        $this->assertSmtpMessageMatchesSnapshot('header-line-breaks');
        $this->assertDoesNotMatchRegularExpression('/^Bcc:/m', str_replace("\r\n", "\n", $this->smtp->wire));
    }

    public function testErrorMessageIsEnglishByDefault(): void
    {
        $this->smtp->rejectSender = true;
        $email = $this->createEmail();

        $this->assertFalse($email->sendEmail('kunde@example.com', 'Betreff', 'Text'));
        $this->assertStringStartsWith('The following From address failed: ', $email->getErrorInfo());
    }

    /**
     * The error tests pin the text of the SMTP error only. In production Email::send() would
     * then retry with mail(); setMailer() is stubbed here, so the retry goes to SMTP again.
     */
    public function testErrorMessageUsesTheLanguageSetOnTheMailer(): void
    {
        $this->smtp->rejectSender = true;
        $email = $this->createEmail();
        $email->setLanguage('de');

        $this->assertFalse($email->sendEmail('kunde@example.com', 'Betreff', 'Text'));
        $this->assertSnapshot('error-message-same-mailer', $email->getErrorInfo() . "\n");
    }

    /**
     * Creating another Email must not reset the language a mailer set. In PHPMailer 6 the
     * language belonged to one mailer; in PHPMailer 7 it is static, and the Email constructor
     * no longer sets it, so it stays as set (#305).
     */
    public function testErrorMessageLanguageAfterAnotherMailerWasCreated(): void
    {
        $this->smtp->rejectSender = true;
        $email = $this->createEmail();
        $email->setLanguage('de');
        $this->createEmail();

        $this->assertFalse($email->sendEmail('kunde@example.com', 'Betreff', 'Text'));
        $this->assertSnapshot('error-message-other-mailer', $email->getErrorInfo() . "\n");
    }

    public function testMailFunctionTransport(): void
    {
        if (\PHP_VERSION_ID < 80000) {
            // PHPMailer writes LF instead of CRLF for mail() on PHP 7 under Linux, and PHP 7's
            // mail() treats folded headers differently, so the message differs by PHP version.
            $this->markTestSkipped('The mail() snapshot is recorded with PHP 8.');
        }

        // mail.add_x_header is off so that PHP adds no header of its own (php.ini-production of
        // PHP 7 turns it on); sendmail_path runs the script through /bin/sh, so no exec bit is
        // needed; display_errors goes to stderr, so that a notice cannot break the JSON on stdout.
        $command = sprintf(
            'O3_MAIL_CAPTURE=%s %s -d mail.add_x_header=0 -d display_errors=stderr -d %s %s 2>%s',
            escapeshellarg($this->captureFile),
            escapeshellarg(PHP_BINARY),
            escapeshellarg('sendmail_path=/bin/sh ' . self::FIXTURE_DIR . 'capture-sendmail.sh -t -i'),
            escapeshellarg(self::FIXTURE_DIR . 'send-with-mail.php'),
            escapeshellarg($this->captureFile . '.err')
        );
        exec($command, $output, $exitCode);
        $output = implode("\n", $output);
        $diagnostics = $output . "\n" . file_get_contents($this->captureFile . '.err');

        $this->assertSame(0, $exitCode, $diagnostics);
        $this->assertSame(['result' => true, 'mailer' => 'mail', 'error' => ''], json_decode($output, true), $diagnostics);
        $this->assertSnapshot(
            'mail-function',
            "# sendmail arguments\n" . file_get_contents($this->captureFile . '.args')
            . "# message\n" . $this->normalize((string) file_get_contents($this->captureFile))
        );
    }

    private function createEmail(): Email
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->method('renderTemplate')->willReturnCallback(
            static function (string $template): string {
                return strpos($template, '/plain/') !== false ? self::PLAIN_BODY : self::HTML_BODY;
            }
        );

        // The content id of an inline image ends up inside the base64-encoded body, so it has to be fixed.
        $utilsObject = $this->createMock(UtilsObject::class);
        $utilsObject->method('generateUId')->willReturn('0123456789abcdef0123456789abcdef');

        // setMailer() is stubbed so that Email::send() keeps the SMTP transport set below although the
        // shop has no SMTP host; smtpConnect() is stubbed so that no server is needed;
        // _sendMailErrorMsg() would send a second mail.
        $email = $this->getMockBuilder(Email::class)
            ->onlyMethods(['setMailer', 'smtpConnect', '_sendMailErrorMsg', 'getRenderer', 'getUtilsObjectInstance'])
            ->getMock();
        $email->method('smtpConnect')->willReturn(true);
        $email->method('_sendMailErrorMsg')->willReturn(true);
        $email->method('getRenderer')->willReturn($renderer);
        $email->method('getUtilsObjectInstance')->willReturn($utilsObject);

        $email->setShop($this->shop);
        $email->Mailer = 'smtp';
        $email->setSMTPInstance($this->smtp);

        return $email;
    }

    /**
     * Snapshots the SMTP session as sent, with the message after DATA shown separately: the
     * message as it went over the wire (without the final "."), normalized. Core\Email encodes
     * every body as base64, so no line starts with "." and dot-stuffing never comes into play.
     */
    private function assertSmtpMessageMatchesSnapshot(string $name): void
    {
        $wire = $this->smtp->wire;
        $start = strpos($wire, "DATA\r\n");
        $this->assertNotFalse($start, 'No DATA command sent: ' . $wire);
        $start += strlen("DATA\r\n");
        $end = strpos($wire, "\r\n.\r\n", $start);
        $this->assertNotFalse($end, 'Message not ended with <CRLF>.<CRLF>.');
        $end += strlen("\r\n");

        $session = substr($wire, 0, $start) . "<message>\r\n" . substr($wire, $end);
        $this->assertSame(substr_count($session, "\n"), substr_count($session, "\r\n"), 'SMTP commands must end with CRLF.');

        $this->assertSnapshot(
            $name,
            "# SMTP session\n" . str_replace("\r\n", "\n", $session)
            . "# message\n" . $this->normalize(substr($wire, $start, $end - $start))
        );
    }

    private function assertSnapshot(string $name, string $actual): void
    {
        // Git may change CR bytes in a checkout, so the snapshot files hold them as <CR>.
        $actual = str_replace("\r", '<CR>', $actual);
        $file = self::SNAPSHOT_DIR . $name . '.txt';
        if (getenv('O3_UPDATE_EMAIL_SNAPSHOTS')) {
            file_put_contents($file, $actual);
            $this->markTestIncomplete('Snapshot ' . $name . ' recorded, review the diff.');
        }

        $this->assertFileExists($file, 'Record the snapshot with O3_UPDATE_EMAIL_SNAPSHOTS=1.');
        $this->assertSame(file_get_contents($file), $actual);
    }

    /**
     * Names the line endings, replaces the values that change on every run (date, message id,
     * MIME boundaries), decodes base64 text parts and checks image parts against the expected
     * file instead of pinning the theme's image bytes. Line endings inside decoded parts show
     * as <CR>, so that the snapshot files themselves contain only LF.
     */
    private function normalize(string $message): string
    {
        $crlf = substr_count($message, "\r\n");
        $bareLf = substr_count($message, "\n") - $crlf;
        $lineEndings = $bareLf === 0 ? 'CRLF' : ($crlf === 0 ? 'LF' : 'mixed (' . $crlf . ' CRLF, ' . $bareLf . ' LF)');

        $message = str_replace("\r\n", "\n", $message);
        $message = '# line endings: ' . $lineEndings . "\n" . rtrim($message, "\n") . "\n";
        $message = preg_replace(
            '/^Date: [A-Z][a-z]{2}, \d{1,2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} [+-]\d{4}$/m',
            'Date: <date>',
            $message
        );
        $message = preg_replace('/^Message-ID: <[^@<>\s]+@[^@<>\s]+>$/m', 'Message-ID: <message-id>', $message);

        preg_match_all('/boundary="([^"]+)"/', $message, $boundaries);
        foreach (array_values(array_unique($boundaries[1])) as $index => $boundary) {
            $message = str_replace($boundary, '<boundary-' . ($index + 1) . '>', $message);
        }

        return preg_replace_callback(
            '/^(Content-Type: ([^;\n]+)[^\n]*\n(?:[^\n]+\n)*?Content-Transfer-Encoding: base64\n(?:[^\n]+\n)*?)\n((?:[A-Za-z0-9+\/=]+\n)+)/m',
            function (array $part): string {
                $content = base64_decode(str_replace("\n", '', $part[3]), true);
                $this->assertNotFalse($content, 'Invalid base64 in a part.');
                if (strpos($part[2], 'image/') === 0) {
                    $this->assertNotNull($this->expectedImage, 'Unexpected image part.');
                    $this->assertSame(file_get_contents($this->expectedImage), $content, 'Image part differs from the file.');

                    return $part[1] . "\n<bytes of " . basename($this->expectedImage) . ">\n";
                }

                $width = max(array_map('strlen', explode("\n", rtrim($part[3], "\n"))));

                return $part[1] . "\n<base64-decoded, lines of " . $width . ">\n"
                    . str_replace("\r", '<CR>', $content) . "\n</base64-decoded>\n";
            },
            $message
        );
    }
}
