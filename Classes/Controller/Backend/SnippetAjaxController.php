<?php
declare(strict_types=1);

namespace nkfire\RescueReports\Controller\Backend;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Html\DefaultSanitizerBuilder;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SnippetAjaxController
{
    private const TABLE = 'tx_rescuereports_domain_model_snippet';

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || !$user->check('tables_select', self::TABLE)) {
            return new JsonResponse([], 403);
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable(self::TABLE);

        $rows = $queryBuilder
            ->select('uid', 'pid', 'title', 'category', 'content')
            ->from(self::TABLE)
            ->where('hidden = 0', 'deleted = 0')
            ->orderBy('sorting', 'ASC')
            ->executeQuery();

        $snippets = [];
        $accessByPid = [];
        $sanitizer = GeneralUtility::makeInstance(DefaultSanitizerBuilder::class)->build();
        while ($row = $rows->fetchAssociative()) {
            $pid = (int)$row['pid'];
            $accessByPid[$pid] ??= $this->canReadFolder($user, $pid);
            if (!$accessByPid[$pid]) {
                continue;
            }
            $snippets[] = [
                'id'       => 'snippet_' . (int)$row['uid'],
                'title'    => $row['title'],
                'category' => $row['category'],
                'html'     => $sanitizer->sanitize((string)$row['content']),
            ];
        }

        return new JsonResponse($snippets, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function canReadFolder(BackendUserAuthentication $user, int $pid): bool
    {
        if ($pid === 0) {
            return $user->isAdmin();
        }
        $page = $pid > 0 ? BackendUtility::getRecord('pages', $pid) : null;
        // TYPO3 checks both the page permission and the user's web mounts.
        return $page !== null && $user->doesUserHaveAccess($page, Permission::PAGE_SHOW);
    }
}
