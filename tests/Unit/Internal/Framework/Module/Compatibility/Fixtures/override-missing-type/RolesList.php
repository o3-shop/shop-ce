<?php

namespace CompatFixture\OverrideMissingType;

class RolesList extends \OxidEsales\Eshop\Application\Model\RightsRolesElementsList
{
    public function getQueryBuilder(): \Gone\QueryBuilder
    {
    }
}
