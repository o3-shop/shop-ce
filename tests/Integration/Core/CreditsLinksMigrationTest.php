<?php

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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Integration\Core;

use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\EshopCommunity\Migrations\Version20261202090000;
use OxidEsales\TestingLibrary\UnitTestCase;

/**
 * Version20261202090000 rewrites the two dead links of the credits page (o3-shop/o3-shop#283).
 */
class CreditsLinksMigrationTest extends UnitTestCase
{
    private const OLD_TEXT = '<p>or see <a href="http://www.o3-shop.com/en/products/community-edition/gpl-v3-faq">'
        . 'O3-Shop\'s GPLv3 FAQ</a>.</p><p>A <a href="http://www.o3-shop.com/en/company/about-o3-shop/'
        . 'third-party-licenses">complete list of third-party software included in O3-Shop</a> is publicly available.</p>';

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/source/migration/data/Version20261202090000.php';
    }

    public function testOldLinksAreReplacedInEveryLanguageColumn(): void
    {
        $database = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC);
        $original = $database->getRow('SELECT * FROM oxcontents WHERE OXLOADID = ?', ['oxcredits']);
        $this->assertNotEmpty($original, 'The credits page is missing in oxcontents.');

        try {
            $database->execute(
                'UPDATE oxcontents SET OXCONTENT = ?, OXCONTENT_1 = ?, OXCONTENT_2 = ?, OXCONTENT_3 = ? '
                . 'WHERE OXLOADID = ?',
                [self::OLD_TEXT, self::OLD_TEXT, 'untouched', self::OLD_TEXT . ' edited', 'oxcredits']
            );

            $this->runMigration($database);

            $row = $database->getRow(
                'SELECT OXCONTENT, OXCONTENT_1, OXCONTENT_2, OXCONTENT_3 FROM oxcontents WHERE OXLOADID = ?',
                ['oxcredits']
            );
            $expected = '<p>or see the <a href="https://www.gnu.org/licenses/gpl-faq.html">FSF\'s GPL FAQ</a>.</p>'
                . '<p>The licenses of the included packages are listed by <code>composer licenses --no-dev</code>,'
                . ' run in the shop\'s installation directory.</p>';
            $this->assertSame($expected, $row['OXCONTENT']);
            $this->assertSame($expected, $row['OXCONTENT_1']);
            $this->assertSame('untouched', $row['OXCONTENT_2']);
            $this->assertSame($expected . ' edited', $row['OXCONTENT_3']);

            // Idempotent: a second run changes nothing.
            $this->runMigration($database);
            $this->assertSame($row, $database->getRow(
                'SELECT OXCONTENT, OXCONTENT_1, OXCONTENT_2, OXCONTENT_3 FROM oxcontents WHERE OXLOADID = ?',
                ['oxcredits']
            ));
        } finally {
            $database->execute(
                'UPDATE oxcontents SET OXCONTENT = ?, OXCONTENT_1 = ?, OXCONTENT_2 = ?, OXCONTENT_3 = ? '
                . 'WHERE OXLOADID = ?',
                [$original['OXCONTENT'], $original['OXCONTENT_1'], $original['OXCONTENT_2'], $original['OXCONTENT_3'], 'oxcredits']
            );
        }
    }

    public function testOnlyTheBareUrlIsReplacedWhenTheLinkTextWasEdited(): void
    {
        $database = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC);
        $original = $database->getRow('SELECT OXCONTENT FROM oxcontents WHERE OXLOADID = ?', ['oxcredits']);

        try {
            $database->execute(
                'UPDATE oxcontents SET OXCONTENT = ? WHERE OXLOADID = ?',
                ['<a href="http://www.o3-shop.com/en/products/community-edition/gpl-v3-faq">our FAQ</a>', 'oxcredits']
            );

            $this->runMigration($database);

            $this->assertSame(
                '<a href="https://www.gnu.org/licenses/gpl-faq.html">our FAQ</a>',
                $database->getOne('SELECT OXCONTENT FROM oxcontents WHERE OXLOADID = ?', ['oxcredits'])
            );
        } finally {
            $database->execute(
                'UPDATE oxcontents SET OXCONTENT = ? WHERE OXLOADID = ?',
                [$original['OXCONTENT'], 'oxcredits']
            );
        }
    }

    private function runMigration($database): void
    {
        foreach (Version20261202090000::getStatements() as $sql) {
            $database->execute($sql);
        }
    }
}
