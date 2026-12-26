<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Compatibility;

use TYPO3\CMS\Core\ExpressionLanguage\AbstractProvider;

final class Conditions extends AbstractProvider
{
    public function __construct()
    {
        $this->expressionLanguageVariables['rescueReportsV11'] = Core::isV11();
    }
}
