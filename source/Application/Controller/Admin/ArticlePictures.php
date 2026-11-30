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

use OxidEsales\Eshop\Application\Controller\Admin\AdminDetailsController;
use OxidEsales\Eshop\Application\Model\Article;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\ExceptionToDisplay;
use OxidEsales\Eshop\Core\Field;
use OxidEsales\Eshop\Core\Registry;

/**
 * Admin article picture manager.
 * Collects information about article's used pictures, there is possibility to
 * upload any other picture, etc.
 * Admin Menu: Manage Products -> Articles -> Pictures.
 */
class ArticlePictures extends AdminDetailsController
{
    /**
     * Loads article information - pictures, passes data to Smarty
     * engine, returns name of template file "article_pictures.tpl".
     *
     * @return string
     * @throws DatabaseConnectionException
     */
    public function render()
    {
        parent::render();

        $this->_aViewData['edit'] = $oArticle = oxNew(Article::class);

        $soxId = $this->getEditObjectId();
        if (isset($soxId) && $soxId != '-1') {
            // load object
            $oArticle->load($soxId);
            $oArticle = $this->updateArticle($oArticle);

            // variant handling
            if ($oArticle->oxarticles__oxparentid->value) {
                $oParentArticle = oxNew(Article::class);
                $oParentArticle->load($oArticle->oxarticles__oxparentid->value);
                $this->_aViewData['parentarticle'] = $oParentArticle;
                $this->_aViewData['oxparentid'] = $oArticle->oxarticles__oxparentid->value;
            }
        }

        $this->_aViewData['iPicCount'] = Registry::getConfig()->getConfigParam('iPicCount');

        return 'article_pictures.tpl';
    }

    /**
     * Saves (uploads) pictures to server.
     *
     * @return void
     * @throws DatabaseConnectionException
     */
    public function save()
    {
        $myConfig = Registry::getConfig();

        if ($myConfig->isDemoShop()) {
            // disabling uploading pictures if this is demo shop
            $oEx = oxNew(ExceptionToDisplay::class);
            $oEx->setMessage('ARTICLE_PICTURES_UPLOADISDISABLED');
            Registry::getUtilsView()->addErrorToDisplay($oEx, false);

            return;
        }

        parent::save();

        $oArticle = oxNew(Article::class);
        if ($oArticle->load($this->getEditObjectId())) {
            $oArticle->assign(Registry::getRequest()->getRequestEscapedParameter('editval'));
            Registry::getUtilsFile()->processFiles($oArticle);

            // Show that no new image added
            if (Registry::getUtilsFile()->getNewFilesCounter() == 0) {
                $oEx = oxNew(ExceptionToDisplay::class);
                $oEx->setMessage('NO_PICTURES_CHANGES');
                Registry::getUtilsView()->addErrorToDisplay($oEx, false);
            }

            $oArticle->save();
        }
    }

    /**
     * Deletes selected master picture and all other master pictures
     * where master picture index is higher than currently deleted index.
     * Also deletes custom icon and thumbnail.
     *
     * @return void
     * @throws DatabaseConnectionException
     */
    public function deletePicture()
    {
        $myConfig = Registry::getConfig();

        if ($myConfig->isDemoShop()) {
            // disabling uploading pictures if this is demo shop
            $oEx = oxNew(ExceptionToDisplay::class);
            $oEx->setMessage('ARTICLE_PICTURES_UPLOADISDISABLED');
            Registry::getUtilsView()->addErrorToDisplay($oEx, false);

            return;
        }

        $sOxId = $this->getEditObjectId();
        $iIndex = Registry::getRequest()->getRequestEscapedParameter('masterPicIndex');

        $oArticle = oxNew(Article::class);
        $oArticle->load($sOxId);

        if ($iIndex == 'ICO') {
            // deleting main icon
            $this->_deleteMainIcon($oArticle);
        } elseif ($iIndex == 'TH') {
            // deleting thumbnail
            $this->_deleteThumbnail($oArticle);
        } else {
            $iIndex = (int) $iIndex;
            if ($iIndex > 0) {
                // deleting master picture
                $this->_resetMasterPicture($oArticle, $iIndex, true);
            }
        }

        $oArticle->save();
    }

    /**
     * Deletes selected master picture and all pictures generated
     * from master picture
     *
     * @param Article $oArticle       article object
     * @param int                                         $iIndex         master picture index
     * @param bool                                        $blDeleteMaster if TRUE - deletes and unsets master image file
     * @deprecated Use resetMasterPicture() instead. This underscore-prefixed name is
     *             retained only for backward compatibility with module subclasses that
     *             already override it; new code, including new modules, MUST NOT call
     *             or override _resetMasterPicture().
     */
    protected function _resetMasterPicture($oArticle, $iIndex, $blDeleteMaster = false) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($this->canResetMasterPicture($oArticle, $iIndex)) {
            if (!$oArticle->isDerived()) {
                $oPicHandler = Registry::getPictureHandler();
                $oPicHandler->deleteArticleMasterPicture($oArticle, $iIndex, $blDeleteMaster);
            }

            if ($blDeleteMaster) {
                //reseting master picture field
                $oArticle->{'oxarticles__oxpic' . $iIndex} = new Field();
            }

            // cleaning oxzoom fields
            if (isset($oArticle->{'oxarticles__oxzoom' . $iIndex})) {
                $oArticle->{'oxarticles__oxzoom' . $iIndex} = new Field();
            }

            if ($iIndex == 1) {
                $this->_cleanupCustomFields($oArticle);
            }
        }
    }

    /**
     * Deletes selected master picture and all pictures generated
     * from master picture
     *
     * @param Article $oArticle       article object
     * @param int                                         $iIndex         master picture index
     * @param bool                                        $blDeleteMaster if TRUE - deletes and unsets master image file
     *
     * @internal If your override does not fully replace the behavior, call
     *           parent::resetMasterPicture() (not the deprecated _resetMasterPicture()) so
     *           downstream overrides in the class chain are preserved. Template-method
     *           refactor tracked in o3-shop/o3-shop#108.
     */
    protected function resetMasterPicture(\OxidEsales\Eshop\Application\Model\Article $oArticle, int $iIndex, bool $blDeleteMaster = false)
    {
        $this->_resetMasterPicture($oArticle, $iIndex, $blDeleteMaster);
    }

    /**
     * Deletes main icon file
     *
     * @param Article $oArticle article object
     * @deprecated Use deleteMainIcon() instead. This underscore-prefixed name is retained
     *             only for backward compatibility with module subclasses that already
     *             override it; new code, including new modules, MUST NOT call or override
     *             _deleteMainIcon().
     */
    protected function _deleteMainIcon($oArticle) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($this->canDeleteMainIcon($oArticle)) {
            if (!$oArticle->isDerived()) {
                $oPicHandler = Registry::getPictureHandler();
                $oPicHandler->deleteMainIcon($oArticle);
            }

            //reseting field
            $oArticle->oxarticles__oxicon = new Field();
        }
    }

    /**
     * Deletes main icon file
     *
     * @param Article $oArticle article object
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _deleteMainIcon(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make deleteMainIcon() the canonical override target.
     */
    protected function deleteMainIcon(\OxidEsales\Eshop\Application\Model\Article $oArticle)
    {
        $this->_deleteMainIcon($oArticle);
    }

    /**
     * Deletes thumbnail file
     *
     * @param Article $oArticle article object
     * @deprecated Use deleteThumbnail() instead. This underscore-prefixed name is retained
     *             only for backward compatibility with module subclasses that already
     *             override it; new code, including new modules, MUST NOT call or override
     *             _deleteThumbnail().
     */
    protected function _deleteThumbnail($oArticle) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($this->canDeleteThumbnail($oArticle)) {
            if (!$oArticle->isDerived()) {
                $oPicHandler = Registry::getPictureHandler();
                $oPicHandler->deleteThumbnail($oArticle);
            }

            //reseting field
            $oArticle->oxarticles__oxthumb = new Field();
        }
    }

    /**
     * Deletes thumbnail file
     *
     * @param Article $oArticle article object
     *
     * @internal Public delegate during the #107 transition. Module subclasses
      *           SHOULD override _deleteThumbnail(), not this — internal call paths
      *           bypass this name. Issue #108 will eventually invert this and
      *           make deleteThumbnail() the canonical override target.
     */
    protected function deleteThumbnail(\OxidEsales\Eshop\Application\Model\Article $oArticle)
    {
        $this->_deleteThumbnail($oArticle);
    }

    /**
     * Cleans up article custom fields oxicon and oxthumb. If there is custom
     * icon or thumb picture, leaves records untouched.
     *
     * @param Article $oArticle article object
     * @deprecated Use cleanupCustomFields() instead. This underscore-prefixed name is
     *             retained only for backward compatibility with module subclasses that
     *             already override it; new code, including new modules, MUST NOT call
     *             or override _cleanupCustomFields().
     */
    protected function _cleanupCustomFields($oArticle) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sIcon = $oArticle->oxarticles__oxicon->value;
        $sThumb = $oArticle->oxarticles__oxthumb->value;

        if ($sIcon == 'nopic.jpg') {
            $oArticle->oxarticles__oxicon = new Field();
        }

        if ($sThumb == 'nopic.jpg') {
            $oArticle->oxarticles__oxthumb = new Field();
        }
    }

    /**
     * Cleans up article custom fields oxicon and oxthumb. If there is custom
     * icon or thumb picture, leaves records untouched.
     *
     * @param Article $oArticle article object
     *
     * @internal If your override does not fully replace the behavior, call
     *           parent::cleanupCustomFields() (not the deprecated _cleanupCustomFields())
     *           so downstream overrides in the class chain are preserved. Template-method
     *           refactor tracked in o3-shop/o3-shop#108.
     */
    protected function cleanupCustomFields(\OxidEsales\Eshop\Application\Model\Article $oArticle)
    {
        $this->_cleanupCustomFields($oArticle);
    }

    /**
     * Method is used for overloading to update article object.
     *
     * @param Article $oArticle
     *
     * @return Article
     */
    protected function updateArticle($oArticle)
    {
        return $oArticle;
    }

    /**
     * Checks if possible to reset master picture.
     *
     * @param Article $oArticle
     * @param int                                         $masterPictureIndex
     *
     * @return bool
     */
    protected function canResetMasterPicture($oArticle, $masterPictureIndex)
    {
        return (bool) $oArticle->{'oxarticles__oxpic' . $masterPictureIndex}->value;
    }

    /**
     * Checks if possible to delete main icon of article.
     *
     * @param Article $oArticle
     *
     * @return bool
     */
    protected function canDeleteMainIcon($oArticle)
    {
        return (bool) $oArticle->oxarticles__oxicon->value;
    }

    /**
     * Checks if possible to delete thumbnail of article.
     *
     * @param Article $oArticle
     *
     * @return bool
     */
    protected function canDeleteThumbnail($oArticle)
    {
        return (bool) $oArticle->oxarticles__oxthumb->value;
    }
}
