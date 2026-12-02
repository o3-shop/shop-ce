<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Finding;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ModuleSource;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;

/**
 * getSmarty()/setSmarty() on the template engine of the TemplateRendererBridgeInterface /
 * TemplateEngineInterface services. In 1.x that engine was Smarty; in 2.0 it delegates to
 * the theme's engine and keeps these methods only as a deprecated BC layer.
 * UtilsView::getSmarty() is not affected.
 */
class LegacySmartyAccessAnalyser implements ModuleCompatibilityAnalyserInterface
{
    private const TEMPLATING_NAMES = [
        'oxidesales\eshopcommunity\internal\framework\templating\templaterendererbridgeinterface',
        'oxidesales\eshopcommunity\internal\framework\templating\templateengineinterface',
        'oxidesales\eshopcommunity\internal\framework\templating\templaterendererinterface',
    ];

    public function analyse(ModuleSource $module): array
    {
        $findings = [];
        $finder = new NodeFinder();
        foreach ($module->files as $file => $statements) {
            $usesTemplatingServices = $finder->findFirst(
                $statements,
                static fn (Node $node): bool => $node instanceof Node\Name
                    && in_array(strtolower($node->toString()), self::TEMPLATING_NAMES, true)
            ) !== null;

            foreach ($finder->findInstanceOf($statements, MethodCall::class) as $call) {
                $method = $call->name instanceof Identifier ? $call->name->toLowerString() : '';
                if (!in_array($method, ['getsmarty', 'setsmarty'], true)) {
                    continue;
                }
                $onTemplateEngine = $call->var instanceof MethodCall
                    && $call->var->name instanceof Identifier
                    && $call->var->name->toLowerString() === 'gettemplateengine';
                if (!$onTemplateEngine && !$usesTemplatingServices) {
                    continue;
                }
                $findings[] = new Finding(
                    Finding::WARNING,
                    $file,
                    $call->getStartLine(),
                    sprintf('%s() on the template engine is deprecated; the engine is no longer Smarty.', $call->name),
                    'Inject OxidEsales\EshopCommunity\Internal\Framework\Smarty\Legacy\LegacySmartyEngineInterface '
                    . 'and call ' . $call->name . '() on it.'
                );
            }
        }

        return $findings;
    }
}
