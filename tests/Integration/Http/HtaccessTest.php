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
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

namespace OxidEsales\EshopCommunity\Tests\Integration\Http;

/**
 * Testing that the .htaccess rules are as expected.
 *
 * @package OxidEsales\EshopCommunity\Tests\Integration\Http
 */
class HtaccessTest extends \OxidEsales\TestingLibrary\UnitTestCase
{
    /**
     * Assure, that we get a HTTP code 301 for redirected file extensions.
     */
    public function testHtAccessRewrite301ForRedirectedFileExtensions()
    {
        $response = $this->callCurl('/file.someExtension');

        $this->assertHttpCode($response, 'All files with a not defined extension are redirected with code "301 Moved Permanently"', '301 Moved Permanently');
    }

    /**
     * Assure, that we get the wished HTTP code for the O3-Shop folders.
     *
     * @dataProvider dataProviderTestHtAccessRewrite
     *
     * @param string $urlPart   The URL part to the file or directory we want to check now.
     * @param string $httpError The HTTP error we want to check now.
     */
    public function testHtAccessRewrite($urlPart, $httpError)
    {
        $response = $this->callCurl($urlPart);

        $this->assertHttpCode($response, "All files and directories, which should not be publicly available are redirected with code \"$httpError\"", $httpError);
    }

    /**
     * Files in the compile dir (compiled templates, the DI container, caches) must never be served.
     * source/tmp/.htaccess got lost in a5515bc8 and every release since v1.5.1 served them with 200.
     */
    public function testFilesInTheCompileDirAreNotPubliclyAvailable(): void
    {
        $file = $this->getConfig()->getConfigParam('sCompileDir') . '/o3_htaccess_probe.txt';
        file_put_contents($file, 'must not be served');

        try {
            $response = $this->callCurl('/tmp/o3_htaccess_probe.txt');
        } finally {
            unlink($file);
        }

        $this->assertHttpCode($response, 'Files in tmp/ are not publicly available.', '403 Forbidden');
    }

    /**
     * Data provider for the testHtAccess test.
     *
     * @return array The test cases to look at.
     */
    public function dataProviderTestHtAccessRewrite()
    {
        return [
            ['urlPart' => '/migration', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/migration/data', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/migration/data/Version20170718124421.php', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/migration/project_data', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/migration/project_data/', 'httpError' => '403 Forbidden'],

            ['urlPart' => '/admin', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/Application', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/bin', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/cache', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/Core', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/export', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/log', 'httpError' => '403 Forbidden'],
            ['urlPart' => '/modules', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/out', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/Setup', 'httpError' => '301 Moved Permanently'],
            ['urlPart' => '/tmp', 'httpError' => '403 Forbidden'],
        ];
    }

    /**
     * Assure, that we get no HTTP code 301 for not redirected file extensions.
     *
     * @dataProvider dataProviderTestHtAccessRewriteForFileExtensions
     *
     * @param string $fileExtension The extension of the file we want to check right now.
     * @param string $message       The message we want to show, if the cURL response is a 301.
     */
    public function testHtAccessRewrite301ForNotRedirectedFileExtensions($fileExtension, $message)
    {
        $response = $this->callCurl('/file.' . $fileExtension);

        $this->assertNoHttpCode301($message, $response);
    }

    public function dataProviderTestHtAccessRewriteForFileExtensions()
    {
        return [
            ['html', 'html files are not redirected with 301'],
            ['jpg', 'jpg files are not redirected with 301'],
            ['jpeg', 'jpeg files are not redirected with 301'],
            ['css', 'css files are not redirected with 301'],
            ['pdf', 'pdf files are not redirected with 301'],
            ['doc', 'doc files are not redirected with 301'],
            ['gif', 'gif files are not redirected with 301'],
            ['png', 'png files are not redirected with 301'],
            ['js', 'js files are not redirected with 301'],
            ['htc', 'htc files are not redirected with 301'],
            ['svg', 'svg files are not redirected with 301'],
            ['HTML', 'HTML FILES ARE NOT REDIRECTED WITH 301'],
            ['JPG', 'JPG FILES ARE NOT REDIRECTED WITH 301'],
            ['JPEG', 'JPEG FILES ARE NOT REDIRECTED WITH 301'],
            ['CSS', 'CSS FILES ARE NOT REDIRECTED WITH 301'],
            ['PDF', 'PDF FILES ARE NOT REDIRECTED WITH 301'],
            ['DOC', 'DOC FILES ARE NOT REDIRECTED WITH 301'],
            ['GIF', 'GIF FILES ARE NOT REDIRECTED WITH 301'],
            ['PNG', 'PNG FILES ARE NOT REDIRECTED WITH 301'],
            ['JS', 'JS FILES ARE NOT REDIRECTED WITH 301'],
            ['HTC', 'HTC FILES ARE NOT REDIRECTED WITH 301'],
            ['SVG', 'SVG FILES ARE NOT REDIRECTED WITH 301'],
        ];
    }

    /**
     * Call an O3-Shop file URL over the shell cURL command. Assure, that the cURL command didn't failed.
     *
     * @param string $fileUrlPart The URL part pointing to the file we want to get over cURL.
     *
     * @return string The response of the cURL call.
     */
    protected function callCurl($fileUrlPart)
    {
        $url = $this->getConfig()->getShopUrl(1) . $fileUrlPart;

        $oCurl = oxNew(\OxidEsales\Eshop\Core\Curl::class);
        $oCurl->setOption('CURLOPT_HEADER', true);
        $oCurl->setUrl($url);

        return $oCurl->execute();
    }

    /**
     * Assure, that the given cURL response is a wished HTTP code.
     *
     * @param string      $response  The response of the cURL call.
     * @param null|string $httpError The HTTP error we expect here.
     * @param string      $message   The message we show, if the given response is not the HTTP code.
     */
    protected function assertHttpCode($response, $message, $httpError)
    {
        $this->assertStringContainsString($httpError, $response, $message);
    }

    /**
     * Assure, that the given cURL response isn't a HTTP code 301.
     *
     * @param string $response The response of the cURL call.
     * @param string $message  The message we show, if the given response is a HTTP code 301.
     */
    protected function assertNoHttpCode301($response, $message)
    {
        $this->assertStringNotContainsString('301 Moved Permanently', $response, $message);
    }
}
