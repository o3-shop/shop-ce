<?php

namespace CompatFixture\Override;

class Article extends Article_parent
{
    protected function getLink(?int $iLang = null)
    {
        return '';
    }

    protected function _getAttribsString($sAttributeSql, &$iCnt)
    {
    }
}
