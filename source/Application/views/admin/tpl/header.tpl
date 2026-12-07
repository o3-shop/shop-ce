<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html id="top">
<head>
    [{block name="admin_header_head"}]
        <title>[{oxmultilang ident="NAVIGATION_TITLE"}]</title>
        <link rel="stylesheet" href="[{$oViewConf->getResourceUrl('nav.css')}]">
        [{assign var="sColorsCss" value=$oViewConf->getEdition()|lower|string_format:"colors_%s.css"}]
        <link rel="stylesheet" href="[{$oViewConf->getResourceUrl($sColorsCss)}]">
        <link rel="stylesheet" href="[{$oViewConf->getResourceUrl('css/libs/fontawesome/fontawesome.css')}]">
        <link rel="stylesheet" href="[{$oViewConf->getResourceUrl('css/libs/fontawesome/solid.css')}]">
        <link rel="stylesheet" href="[{$oViewConf->getResourceUrl('css/libs/fontawesome/brands.css')}]">
        <meta http-equiv="Content-Type" content="text/html; charset=[{$charset}]">
    [{/block}]
</head>
<body>
    [{include file='include/header_links.tpl'}]
    <div class="version">
        <b>
            [{$oView->getShopFullEdition()}]
            [{$oView->getShopVersion()}]
            [{$oView->getSupportMarker()}]
        </b>
        [{block name="admin_header_updatecheck_button"}]
        [{if !$updateCheckResult || $updateCheckResult->areProvidersReachable()}]
        <a href="[{$oViewConf->getSelfLink()}]&cl=navigation&item=home.tpl&forceUpdateCheck=1" target="basefrm" style="margin-left:10px;" title="[{oxmultilang ident="UPDATECHECK_BUTTON"}]"><i class="fas fa-sync-alt"></i></a>
        [{/if}]
        [{/block}]
    </div>
</body>
</html>
