<?php

declare(strict_types=1);

namespace Mediaflow\Mediaflow\EventListener;

use Doctrine\DBAL\ParameterType;
use Mediaflow\Mediaflow\Service\UsageService;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Event listener for file reference changes (mount/unmount on pages)
 */
final class FileReferenceEventListener
{
    protected LoggerInterface $logger;
    protected UsageService $usageService;

    public function __construct()
    {
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger('MediaflowExtension');
        $this->usageService = GeneralUtility::makeInstance(UsageService::class);
    }

    /**
     * Hook called after DataHandler processes commands
     */
    public function processCmdmap_postProcess(string $command, string $table, int $id, $value, DataHandler $dataHandler, bool|array $pasteUpdate, array $pasteDatamap): void
    {
        // Only handle sys_file_reference deletions
        if ($table !== 'sys_file_reference' || $command !== 'delete') {
            return;
        }

        try {
            $this->handleFileReferenceDeletion($id);
        } catch (\Exception $e) {
            $this->logger->error('Error handling file reference deletion', [
                'exception' => $e,
                'referenceUid' => $id
            ]);
        }
    }

    /**
     * Hook called after DataHandler processes datamap
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, int|string $id, array $fieldArray, DataHandler $dataHandler): void
    {
        // Only handle sys_file_reference creation
        if ($table !== 'sys_file_reference' || $status !== 'new') {
            return;
        }

        try {
            // Get the real ID after DataHandler has processed it
            $realId = $dataHandler->substNEWwithIDs[$id] ?? $id;
            if (is_string($realId)) {
                $realId = (int)$realId;
            }
            // Use a small delay to ensure the database record is fully committed
            // We'll fetch the data directly from the database
            $this->handleFileReferenceCreation($realId);
        } catch (\Exception $e) {
            $this->logger->error('Error handling file reference creation', [
                'exception' => $e,
                'referenceUid' => $id
            ]);
        }
    }

    /**
     * Handle file reference deletion
     */
    protected function handleFileReferenceDeletion(int $referenceUid): void
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
                ->getQueryBuilderForTable('sys_file_reference');

            // Get the file reference data (including soft-deleted records)
            // Note: We need to disable restrictions to query deleted records
            $queryBuilder->getRestrictions()->removeAll();

            $reference = $queryBuilder
                ->select('uid_local', 'uid_foreign', 'tablenames', 'fieldname')
                ->from('sys_file_reference')
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($referenceUid, ParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAssociative();

            if (!$reference || !$reference['uid_local']) {
                return;
            }

            // Get the file
            $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
            $file = $resourceFactory->getFileObject((int)$reference['uid_local']);

            if (!$file) {
                return;
            }

            $mediaflowId = $this->usageService->getMediaflowIdFromFile($file);
            if (!$mediaflowId) {
                return;
            }

            // Get page UID from reference
            $pageUid = $this->getPageUidFromReference($reference);
            if ($pageUid) {
                $this->logger->info('File reference deleted, reporting to Mediaflow', [
                    'referenceUid' => $referenceUid,
                    'fileUid' => $file->getUid(),
                    'pageUid' => $pageUid,
                    'mediaflowId' => $mediaflowId
                ]);
                $this->usageService->reportFileRemovedFromPage($mediaflowId, $file, $pageUid);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error in handleFileReferenceDeletion', [
                'exception' => $e,
                'referenceUid' => $referenceUid
            ]);
        }
    }

    /**
     * Handle file reference creation
     */
    protected function handleFileReferenceCreation(int $referenceUid): void
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
                ->getQueryBuilderForTable('sys_file_reference');

            $reference = $queryBuilder
                ->select('uid_local', 'uid_foreign', 'tablenames', 'fieldname')
                ->from('sys_file_reference')
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($referenceUid, ParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAssociative();

            if (!$reference || !$reference['uid_local']) {
                return;
            }

            // Get the file
            $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
            $file = $resourceFactory->getFileObject((int)$reference['uid_local']);

            if (!$file) {
                return;
            }

            $mediaflowId = $this->usageService->getMediaflowIdFromFile($file);
            if (!$mediaflowId) {
                return;
            }

            // Get page UID from reference
            $pageUid = $this->getPageUidFromReference($reference);
            if ($pageUid) {
                $this->logger->info('File reference created, reporting to Mediaflow', [
                    'referenceUid' => $referenceUid,
                    'fileUid' => $file->getUid(),
                    'pageUid' => $pageUid,
                    'mediaflowId' => $mediaflowId
                ]);
                $this->usageService->reportFileMountedOnPage($mediaflowId, $file, $pageUid);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error in handleFileReferenceCreation', [
                'exception' => $e,
                'referenceUid' => $referenceUid
            ]);
        }
    }

    /**
     * Get page UID from file reference
     */
    protected function getPageUidFromReference(array $reference): ?int
    {
        // If tablenames is 'pages', uid_foreign is the page UID
        if ($reference['tablenames'] === 'pages') {
            return (int)$reference['uid_foreign'];
        }

        // If tablenames is 'tt_content', get the page UID from the content element
        if ($reference['tablenames'] === 'tt_content') {
            try {
                $queryBuilder = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
                    ->getQueryBuilderForTable('tt_content');
                $queryBuilder->getRestrictions()->removeAll();

                $content = $queryBuilder
                    ->select('pid')
                    ->from('tt_content')
                    ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter((int)$reference['uid_foreign'], ParameterType::INTEGER)))
                    ->executeQuery()
                    ->fetchAssociative();

                return $content ? (int)$content['pid'] : null;
            } catch (\Exception $e) {
                $this->logger->debug('Could not get page UID from content element', [
                    'contentUid' => $reference['uid_foreign'],
                    'exception' => $e->getMessage()
                ]);
            }
        }

        return null;
    }
}

