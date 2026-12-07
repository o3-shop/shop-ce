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

/*
 * Sends one mail through Core\Email and PHP's mail(), the transport a shop without SMTP uses.
 *
 * EmailMessageCharacterizationTest runs this in a child process, because mail() reads
 * sendmail_path, which can only be set when PHP starts (-d sendmail_path=...).
 * Prints the result of Email::sendEmail() and the error text as JSON.
 */

use OxidEsales\Eshop\Application\Model\Shop;
use OxidEsales\Eshop\Core\Email;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Registry;

require dirname(__DIR__, 5) . '/source/bootstrap.php';

$shop = oxNew(Shop::class);
$shop->load(Registry::getConfig()->getShopId());
$shop->oxshops__oxname = new Field('Müller & Söhne Shop', Field::T_RAW);
$shop->oxshops__oxorderemail = new Field('order@example.com', Field::T_RAW);
$shop->oxshops__oxsmtp = new Field('', Field::T_RAW);
$shop->oxshops__oxsmtpuser = new Field('', Field::T_RAW);

$email = oxNew(Email::class);
$email->setShop($shop);
// Enough recipients for a To line longer than 998 characters, the point where PHPMailer 7 folds it.
$recipients = [];
for ($number = 1; $number <= 30; $number++) {
    $recipients[] = 'empfaenger-nummer-' . $number . '@example.com';
}
$result = $email->sendEmail($recipients, 'Lagerbestand niedrig – Größe M', "Artikel 4711 hat nur noch 2 Stück.\n");

echo json_encode(['result' => $result, 'mailer' => $email->getMailer(), 'error' => $email->getErrorInfo()]);
