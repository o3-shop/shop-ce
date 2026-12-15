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

namespace OxidEsales\EshopCommunity\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Dead links on the storefront credits page (issues #283, #332).
 *
 * Shops installed before the fix carry the old credits text in `oxcontents`
 * (OXLOADID 'oxcredits'), linking two www.o3-shop.com pages that no longer
 * exist. Rewrites them like the new initial_data.sql. Only rows that still
 * contain an old URL are touched, so operator-edited texts without them stay
 * as they are and a re-run changes nothing. If an operator edited the link
 * text, only the URL is replaced.
 */
final class Version20261202090000 extends AbstractMigration
{
    private const LOADID = 'oxcredits';
    private const CONTENT_COLUMNS = ['OXCONTENT', 'OXCONTENT_1', 'OXCONTENT_2', 'OXCONTENT_3'];

    private const GPL_FAQ_URL = 'http://www.o3-shop.com/en/products/community-edition/gpl-v3-faq';
    private const LICENSES_URL = 'http://www.o3-shop.com/en/company/about-o3-shop/third-party-licenses';

    /** @var array<string,string> old text => new text; full anchors first, bare URLs as fallback */
    private const REPLACEMENTS = [
        'see <a href="' . self::GPL_FAQ_URL . '">O3-Shop\'s GPLv3 FAQ</a>'
            => 'see the <a href="https://www.gnu.org/licenses/gpl-faq.html">FSF\'s GPL FAQ</a>',
        'A <a href="' . self::LICENSES_URL . '">complete list of third-party software included in O3-Shop</a>'
            . ' is publicly available.'
            => 'The licenses of the included packages are listed by <code>composer licenses --no-dev</code>,'
            . ' run in the shop\'s installation directory.',
        self::GPL_FAQ_URL => 'https://www.gnu.org/licenses/gpl-faq.html',
        self::LICENSES_URL => 'https://github.com/o3-shop/shop-ce',
    ];

    public function getDescription(): string
    {
        return '#283 credits page: replace the dead www.o3-shop.com GPL FAQ and third-party-licenses links';
    }

    /**
     * @return string[]
     */
    public static function getStatements(): array
    {
        $quote = static fn (string $text): string => "'" . str_replace(['\\', "'"], ['\\\\', "''"], $text) . "'";

        $statements = [];
        foreach (self::CONTENT_COLUMNS as $column) {
            $expression = $column;
            foreach (self::REPLACEMENTS as $old => $new) {
                $expression = 'REPLACE(' . $expression . ', ' . $quote($old) . ', ' . $quote($new) . ')';
            }
            $statements[] = "UPDATE `oxcontents` SET `$column` = $expression WHERE `OXLOADID` = '" . self::LOADID . "'"
                . " AND (`$column` LIKE '%" . self::GPL_FAQ_URL . "%' OR `$column` LIKE '%" . self::LICENSES_URL . "%')";
        }

        return $statements;
    }

    public function up(Schema $schema): void
    {
        foreach (self::getStatements() as $sql) {
            $this->addSql($sql);
        }
    }

    /**
     * Not reversible on purpose: the old text only pointed to dead pages.
     */
    public function down(Schema $schema): void
    {
    }
}
