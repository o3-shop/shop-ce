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

namespace OxidEsales\EshopCommunity\Application\Controller\Admin;

use Exception;
use OxidEsales\Eshop\Application\Controller\Admin\AdminDetailsController;
use OxidEsales\Eshop\Application\Model\Category;
use OxidEsales\Eshop\Application\Model\Shop;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\DisplayError;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\NoJsValidator;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\Str;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Domain\Contact\Form\ContactFormBridgeInterface;
use OxidEsales\EshopCommunity\Internal\Framework\FormConfiguration\FieldConfigurationInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Bridge\ModuleSettingBridgeInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Exception\ModuleSettingNotFountException;

/**
 * Admin shop config manager.
 * Collects shop config information, updates it on user submit, etc.
 * Admin Menu: Main Menu -> Core Settings -> General.
 */
class ShopConfiguration extends AdminDetailsController
{
    protected $_sThisTemplate = 'shop_config.tpl';
    protected $_aSkipMultiline = ['aHomeCountry'];
    protected $_aParseFloat = ['iMinOrderPrice'];

    protected $_aConfParams = [
        'bool'   => 'confbools',
        'str'    => 'confstrs',
        'arr'    => 'confarrs',
        'aarr'   => 'confaarrs',
        'select' => 'confselects',
        'num'    => 'confnum',
    ];

    /**
     * Executes parent method parent::render(), passes shop configuration parameters
     * to Smarty and returns name of template file "shop_config.tpl".
     *
     * @return string
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function render()
    {
        $config = Registry::getConfig();

        parent::render();

        $soxId = $this->_aViewData['oxid'] = $this->getEditObjectId();
        if (isset($soxId) && $soxId != '-1') {
            // load object
            $this->_aViewData['edit'] = $shop = $this->_getEditShop($soxId);

            try {
                // category chosen as default
                $this->_aViewData['defcat'] = null;
                if ($shop->oxshops__oxdefcat->value) {
                    $category = oxNew(Category::class);
                    if ($category->load($shop->oxshops__oxdefcat->value)) {
                        $this->_aViewData['defcat'] = $category;
                    }
                }
            } catch (Exception $exception) {
                // on most cases this means that views are broken, so just
                // outputting notice and keeping functionality flow ...
                $this->_aViewData['updateViews'] = 1;
            }

            $aoc = Registry::getRequest()->getRequestEscapedParameter('aoc');
            if ($aoc == 1) {
                $shopDefaultCategoryAjax = oxNew(\OxidEsales\Eshop\Application\Controller\Admin\ShopDefaultCategoryAjax::class);
                $this->_aViewData['oxajax'] = $shopDefaultCategoryAjax->getColumns();

                return 'popups/shop_default_category.tpl';
            }
        }

        $dbVariables = $this->loadConfVars($soxId, $this->_getModuleForConfigVars());
        $confVars = $dbVariables['vars'];
        $confVars['str']['sVersion'] = $config->getConfigParam('sVersion');

        $this->_aViewData['var_constraints'] = $dbVariables['constraints'];
        $this->_aViewData['var_grouping'] = $dbVariables['grouping'];
        foreach ($this->_aConfParams as $type => $param) {
            $this->_aViewData[$param] = $confVars[$type];
        }

        // #251A passing country list
        $countryList = oxNew(\OxidEsales\Eshop\Application\Model\CountryList::class);
        $countryList->loadActiveCountries(Registry::getLang()->getObjectTplLanguage());
        if (isset($confVars['arr']['aHomeCountry']) && count($confVars['arr']['aHomeCountry']) && count($countryList)) {
            foreach ($countryList as $sCountryId => $oCountry) {
                if (in_array($oCountry->oxcountry__oxid->value, $confVars['arr']['aHomeCountry'])) {
                    $countryList[$sCountryId]->selected = '1';
                }
            }
        }

        $this->_aViewData['countrylist'] = $countryList;

        // checking if cUrl is enabled
        $this->_aViewData['blCurlIsActive'] = function_exists('curl_init');

        /** @var ContactFormBridgeInterface $contactFormBridge */
        $contactFormBridge = $this->getContainer()->get(ContactFormBridgeInterface::class);
        $contactFormConfiguration = $contactFormBridge->getContactFormConfiguration();

        /** @var FieldConfigurationInterface $fieldConfiguration */
        foreach ($contactFormConfiguration->getFieldConfigurations() as $fieldConfiguration) {
            $this->_aViewData['contactFormFieldConfigurations'][] = [
                'name' => $fieldConfiguration->getName(),
                'label' => $fieldConfiguration->getLabel(),
                'isRequired' => $fieldConfiguration->isRequired(),
            ];
        }

        return $this->_sThisTemplate;
    }

    /**
     * return theme filter for config variables
     *
     * @return string
     * @deprecated Transitional during #107. Modules SHOULD override _getModuleForConfigVars()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes getModuleForConfigVars() to the canonical override
      *             target and retires _getModuleForConfigVars(); until then, _getModuleForConfigVars() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _getModuleForConfigVars() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return '';
    }

    /**
     * return theme filter for config variables
     *
     * @return string
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _getModuleForConfigVars(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make getModuleForConfigVars() the canonical override target.
     */
    protected function getModuleForConfigVars(): string
    {
        return $this->_getModuleForConfigVars();
    }

    /**
     * Saves shop configuration variables
     */
    public function saveConfVars()
    {
        $config = Registry::getConfig();

        $this->resetContentCache();

        $configValidator = oxNew(NoJsValidator::class);
        foreach ($this->_aConfParams as $existingConfigType => $existingConfigName) {
            $requestValue = Registry::getRequest()->getRequestParameter($existingConfigName);
            if (is_array($requestValue)) {
                foreach ($requestValue as $configName => $newConfigValue) {
                    $oldValue = $config->getConfigParam($configName);
                    if ($newConfigValue !== $oldValue) {
                        $sValueToValidate = is_array($newConfigValue) ? join(', ', $newConfigValue) : $newConfigValue;
                        if (!$configValidator->isValid($sValueToValidate)) {
                            $error = oxNew(DisplayError::class);
                            $error->setFormatParameters(htmlspecialchars($sValueToValidate));
                            $error->setMessage('SHOP_CONFIG_ERROR_INVALID_VALUE');
                            Registry::getUtilsView()->addErrorToDisplay($error);
                            continue;
                        }
                        $this->saveSetting($configName, $existingConfigType, $newConfigValue);
                    }
                }
            }
        }
    }

    /**
     * Saves changed shop configuration parameters.
     */
    public function save()
    {
        // saving config params
        $this->saveConfVars();

        //saving additional fields ("oxshops__oxdefcat"") that goes directly to shop (not config)
        /** @var Shop $shop */
        $shop = oxNew(Shop::class);
        if ($shop->load($this->getEditObjectId())) {
            $shop->assign(Registry::getRequest()->getRequestEscapedParameter('editval'));
            $shop->save();
        }
    }

    /**
     * Load and parse config vars from db.
     * Return value is a map:
     *      'vars'        => config variable values as array[type][name] = value
     *      'constraints' => constraints list as array[name] = constraint
     *      'grouping'    => grouping info as array[name] = grouping
     *
     * @param string $shopId Shop id
     * @param string $moduleId module to load (empty string is for base values)
     *
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function loadConfVars($shopId, $moduleId)
    {
        $configurationVariables = [
            'bool'   => [],
            'str'    => [],
            'arr'    => [],
            'aarr'   => [],
            'select' => [],
        ];
        $constraints = [];
        $groupings = [];
        $database = DatabaseProvider::getDb();
        $rs = $database->select(
            'select cfg.oxvarname,
                    cfg.oxvartype,
                    cfg.oxvarvalue as oxvarvalue,
                        disp.oxvarconstraint,
                        disp.oxgrouping
                from oxconfig as cfg
                    left join oxconfigdisplay as disp
                        on cfg.oxmodule=disp.oxcfgmodule and cfg.oxvarname=disp.oxcfgvarname
                where cfg.oxshopid = :oxshopid
                    and cfg.oxmodule = :oxmodule
                order by disp.oxpos, cfg.oxvarname',
            [
                ':oxshopid' => $shopId,
                ':oxmodule' => $moduleId,
            ]
        );

        if ($rs && $rs->count() > 0) {
            while (!$rs->EOF) {
                list($name, $type, $value, $constraint, $grouping) = $rs->fields;
                $configurationVariables[$type][$name] = $this->_unserializeConfVar($type, $name, $value);
                $constraints[$name] = $this->_parseConstraint($type, $constraint);
                if ($grouping) {
                    if (!isset($groupings[$grouping])) {
                        $groupings[$grouping] = [$name => $type];
                    } else {
                        $groupings[$grouping][$name] = $type;
                    }
                }
                $rs->fetchRow();
            }
        }

        return [
            'vars'        => $configurationVariables,
            'constraints' => $constraints,
            'grouping'    => $groupings,
        ];
    }

    /**
     * parse constraint from type and serialized values
     *
     * @param string $type       variable type
     * @param string $constraint serialized constraint
     *
     * @return array|null
     * @deprecated Transitional during #107. Modules SHOULD override _parseConstraint()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes parseConstraint() to the canonical override
      *             target and retires _parseConstraint(); until then, _parseConstraint() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _parseConstraint($type, $constraint) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($type == 'select') {
            return array_map('trim', explode('|', $constraint));
        }
        return null;
    }

    /**
     * parse constraint from type and serialized values
     *
     * @param string $type       variable type
     * @param string $constraint serialized constraint
     *
     * @return array|null
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _parseConstraint(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make parseConstraint() the canonical override target.
     */
    protected function parseConstraint(string $type, string $constraint): ?array
    {
        return $this->_parseConstraint($type, $constraint);
    }

    /**
     * serialize constraint from type and value
     *
     * @param string $type       variable type
     * @param mixed  $constraint constraint value
     *
     * @return string
     * @deprecated Transitional during #107. Modules SHOULD override _serializeConstraint()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes serializeConstraint() to the canonical override
      *             target and retires _serializeConstraint(); until then, _serializeConstraint() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _serializeConstraint($type, $constraint) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($type == 'select') {
            return implode('|', array_map('trim', $constraint));
        }
        return '';
    }

    /**
     * serialize constraint from type and value
     *
     * @param string $type       variable type
     * @param mixed  $constraint constraint value
     *
     * @return string
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _serializeConstraint(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make serializeConstraint() the canonical override target.
     */
    protected function serializeConstraint(string $type, mixed $constraint): string
    {
        return $this->_serializeConstraint($type, $constraint);
    }

    /**
     * Unserialize config var depending on it's type
     *
     * @param string $type  var type
     * @param string $name  var name
     * @param string $value var value
     *
     * @return mixed
     * @deprecated will be renamed to "unserializeConfVar" in next major
     */
    public function _unserializeConfVar($type, $name, $value) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $str = Str::getStr();
        $data = null;

        switch ($type) {
            case 'bool':
                $data = ($value == 'true' || $value == '1');
                break;

            case 'str':
            case 'select':
            case 'num':
            case 'int':
                $data = $str->htmlentities($value);
                if (in_array($name, $this->_aParseFloat)) {
                    $data = str_replace(',', '.', $data);
                }
                break;

            case 'arr':
                if (in_array($name, $this->_aSkipMultiline)) {
                    $data = unserialize($value);
                } else {
                    $data = $str->htmlentities($this->_arrayToMultiline(unserialize($value)));
                }
                break;

            case 'aarr':
                if (in_array($name, $this->_aSkipMultiline)) {
                    $data = unserialize($value);
                } else {
                    $data = $str->htmlentities($this->_aarrayToMultiline(unserialize($value)));
                }
                break;
        }

        return $data;
    }

    /**
     * Prepares data for storing to database.
     * Example: $sType='aarr', $sName='aModules', $mValue='key1=>val1\key2=>val2'
     *
     * @param string $type  var type
     * @param string $name  var name
     * @param mixed  $value var value
     *
     * @return string
     * @deprecated will be renamed to "serializeConfVar" in next major
     */
    public function _serializeConfVar($type, $name, $value) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $data = $value;

        switch ($type) {
            case 'bool':
                break;

            case 'str':
            case 'select':
            case 'int':
                if (in_array($name, $this->_aParseFloat)) {
                    $data = str_replace(',', '.', $data);
                }
                break;

            case 'arr':
                if (!is_array($value)) {
                    $data = $this->_multilineToArray($value);
                }
                break;

            case 'aarr':
                $data = $this->_multilineToAarray($value);
                break;
        }

        return $data;
    }

    /**
     * Converts simple array to multiline text. Returns this text.
     *
     * @param array $input Array with text
     *
     * @return string
     * @deprecated Transitional during #107. Modules SHOULD override _arrayToMultiline()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes arrayToMultiline() to the canonical override
      *             target and retires _arrayToMultiline(); until then, _arrayToMultiline() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _arrayToMultiline($input) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return implode("\n", (array) $input);
    }

    /**
     * Converts simple array to multiline text. Returns this text.
     *
     * @param array $input Array with text
     *
     * @return string
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _arrayToMultiline(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make arrayToMultiline() the canonical override target.
     */
    protected function arrayToMultiline(array $input): string
    {
        return $this->_arrayToMultiline($input);
    }

    /**
     * Converts Multiline text to simple array. Returns this array.
     *
     * @param string $multiline Multiline text
     *
     * @return array|void
     * @deprecated Transitional during #107. Modules SHOULD override _multilineToArray()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes multilineToArray() to the canonical override
      *             target and retires _multilineToArray(); until then, _multilineToArray() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _multilineToArray($multiline) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $array = explode("\n", $multiline);
        if (is_array($array)) {
            foreach ($array as $key => $value) {
                $array[$key] = trim($value);
                if ($array[$key] == '') {
                    unset($array[$key]);
                }
            }

            return $array;
        }
    }

    /**
     * Converts Multiline text to simple array. Returns this array.
     *
     * @param string $multiline Multiline text
     *
     * @return array|void
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _multilineToArray(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make multilineToArray() the canonical override target.
     */
    protected function multilineToArray(string $multiline)
    {
        return $this->_multilineToArray($multiline);
    }

    /**
     * Converts associative array to multiline text. Returns this text.
     *
     * @param array $input Array to convert
     *
     * @return string|void
     * @deprecated Transitional during #107. Modules SHOULD override _aarrayToMultiline()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes aarrayToMultiline() to the canonical override
      *             target and retires _aarrayToMultiline(); until then, _aarrayToMultiline() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _aarrayToMultiline($input) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if (is_array($input)) {
            $multiline = '';
            foreach ($input as $key => $value) {
                if ($multiline) {
                    $multiline .= "\n";
                }
                $multiline .= $key . ' => ' . $value;
            }

            return $multiline;
        }
    }

    /**
     * Converts associative array to multiline text. Returns this text.
     *
     * @param array $input Array to convert
     *
     * @return string|void
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _aarrayToMultiline(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make aarrayToMultiline() the canonical override target.
     */
    protected function aarrayToMultiline(array $input)
    {
        return $this->_aarrayToMultiline($input);
    }

    /**
     * Converts Multiline text to associative array. Returns this array.
     *
     * @param string $multiline Multiline text
     *
     * @return array
     * @deprecated Transitional during #107. Modules SHOULD override _multilineToAarray()
      *             for now — internal call paths route through it. The
      *             longer-term direction (issue #108) is a template-method
      *             refactor that promotes multilineToAarray() to the canonical override
      *             target and retires _multilineToAarray(); until then, _multilineToAarray() is the
      *             safe override target. Plan extension work with both stages
      *             in mind.
     */
    protected function _multilineToAarray($multiline) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $string = Str::getStr();
        $array = [];
        $lines = explode("\n", $multiline);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line != '' && $string->preg_match('/(.+)=>(.+)/', $line, $regs)) {
                $key = trim($regs[1]);
                $value = trim($regs[2]);
                if ($key != '' && $value != '') {
                    $array[$key] = $value;
                }
            }
        }

        return $array;
    }

    /**
     * Converts Multiline text to associative array. Returns this array.
     *
     * @param string $multiline Multiline text
     *
     * @return array
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _multilineToAarray(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make multilineToAarray() the canonical override target.
     */
    protected function multilineToAarray(string $multiline): array
    {
        return $this->_multilineToAarray($multiline);
    }

    /**
     * Returns active/editable object id
     *
     * @return string
     */
    public function getEditObjectId()
    {
        $editId = parent::getEditObjectId();
        if (!$editId) {
            return Registry::getConfig()->getShopId();
        }

        return $editId;
    }

    /**
     * @param string $configName
     * @param string $existingConfigType
     * @param mixed $configValue
     */
    private function saveSetting(string $configName, string $existingConfigType, $configValue): void
    {
        $shopId = $this->getEditObjectId();
        $module = $this->_getModuleForConfigVars();
        $config = Registry::getConfig();
        $preparedConfigValue = $this->_serializeConfVar($existingConfigType, $configName, $configValue);
        if (strpos($module, 'module:') !== false) {
            $moduleId = explode(':', $module)[1];
            $moduleSettingBridge = ContainerFactory::getInstance()
                ->getContainer()
                ->get(ModuleSettingBridgeInterface::class);
            try {
                $moduleSettingBridge->save($configName, $preparedConfigValue, $moduleId);
            } catch (ModuleSettingNotFountException $exception) {
                Registry::getLogger()->warning(
                    "Module \"$moduleId\" setting \"$configName\" is missing in metadata.php or configuration file.",
                    [$exception]
                );
                $config->saveShopConfVar($existingConfigType, $configName, $preparedConfigValue, $shopId, $module);
            }
        } else {
            $config->saveShopConfVar($existingConfigType, $configName, $preparedConfigValue, $shopId, $module);
        }
    }
}
