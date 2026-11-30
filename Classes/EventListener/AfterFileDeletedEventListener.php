<?php

declare(strict_types=1);

namespace Mediaflow\Mediaflow\EventListener;

use Mediaflow\Mediaflow\Service\UsageService;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\Event\AfterFileDeletedEvent;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Event listener for file deletion
 */
final class AfterFileDeletedEventListener
{
    protected LoggerInterface $logger;
    protected UsageService $usageService;

    public function __construct()
    {
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger('MediaflowExtension');
        $this->usageService = GeneralUtility::makeInstance(UsageService::class);
    }

    public function __invoke(AfterFileDeletedEvent $event): void
    {
        try {
            $file = $event->getFile();
            $mediaflowId = $this->usageService->getMediaflowIdFromFile($file);

            if ($mediaflowId) {
                $this->logger->info('File deleted, reporting to Mediaflow', [
                    'fileUid' => $file->getUid(),
                    'mediaflowId' => $mediaflowId
                ]);
                $this->usageService->reportFileDeleted($mediaflowId, $file);
            }
        } catch (\Exception $e) {
            $this->logger->error('Error handling file deletion event', [
                'exception' => $e,
                'fileUid' => $event->getFile()->getUid()
            ]);
        }
    }
}

