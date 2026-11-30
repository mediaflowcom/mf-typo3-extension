<?php

declare(strict_types=1);

namespace Mediaflow\Mediaflow\Service;

use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Service for reporting Mediaflow usage
 */
class UsageService
{
    protected LoggerInterface $logger;

    public function __construct()
    {
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger('MediaflowExtension');
    }

    /**
     * Report usage when a file is imported into TYPO3
     */
    public function reportFileImported(int $mediaflowId, File $file): void
    {
        $fileUid = $file->getUid();
        $fileMetadataTitle = "Edit File Metadata \"" . $file->getName() . "\"";

        $siteInfo = $this->getCurrentSiteInfo();
        $domain = GeneralUtility::getIndpEnv('TYPO3_REQUEST_HOST') ?? $siteInfo['domain'];
        $path = "/typo3/record/edit?";
        $params = urlencode("edit[sys_file_metadata][" . $fileUid . "]");
        $fragment = "=edit";
        $fileMetadataUrl = $domain . $path . $params . $fragment;

        $this->reportUsage($mediaflowId, [
            'types' => ['web'],
            'date' => date('Y-m-d'),
            'contact' => $this->getContactString(),
            'amount' => '1',
            'project' => 'TYPO3',
            'description' => 'File imported into TYPO3',
            'web' => [
                'page' => $fileMetadataUrl,
                'pageName' => $fileMetadataTitle
            ]
        ]);
    }

    /**
     * Report usage when a file is mounted on a page
     */
    public function reportFileMountedOnPage(int $mediaflowId, File $file, int $pageUid, string $pageTitle = ''): void
    {
        $siteInfo = $this->getCurrentSiteInfo();
        $domain = GeneralUtility::getIndpEnv('TYPO3_REQUEST_HOST') ?? $siteInfo['domain'];
        $pageUrl = $domain . "/typo3/record/edit?edit[pages][" . $pageUid . "]=edit";

        if (empty($pageTitle)) {
            $pageTitle = $this->getPageTitle($pageUid);
        }

        $this->reportUsage($mediaflowId, [
            'types' => ['web'],
            'date' => date('Y-m-d'),
            'contact' => $this->getContactString(),
            'amount' => '1',
            'project' => 'TYPO3',
            'description' => 'File mounted on page',
            'web' => [
                'page' => $pageUrl,
                'pageName' => $pageTitle
            ]
        ]);
    }

    /**
     * Report usage when a file is removed from a page
     */
    public function reportFileRemovedFromPage(int $mediaflowId, File $file, int $pageUid, string $pageTitle = ''): void
    {
        $siteInfo = $this->getCurrentSiteInfo();
        $domain = GeneralUtility::getIndpEnv('TYPO3_REQUEST_HOST') ?? $siteInfo['domain'];
        $pageUrl = $domain . "/typo3/record/edit?edit[pages][" . $pageUid . "]=edit";

        if (empty($pageTitle)) {
            $pageTitle = $this->getPageTitle($pageUid);
        }

        $this->reportUsage($mediaflowId, [
            'types' => ['web'],
            'date' => date('Y-m-d'),
            'contact' => $this->getContactString(),
            'amount' => '1',
            'project' => 'TYPO3',
            'description' => 'File removed from page',
            'web' => [
                'page' => $pageUrl,
                'pageName' => $pageTitle
            ]
        ]);
    }

    /**
     * Report usage when a file is deleted from TYPO3
     */
    public function reportFileDeleted(int $mediaflowId, FileInterface $file): void
    {
        $this->reportUsage($mediaflowId, [
            'types' => ['web'],
            'date' => date('Y-m-d'),
            'contact' => $this->getContactString(),
            'amount' => '1',
            'project' => 'TYPO3',
            'description' => 'File deleted from TYPO3',
            'web' => [
                'page' => '',
                'pageName' => 'File deleted'
            ]
        ]);
    }

    /**
     * Get Mediaflow ID from file metadata
     */
    public function getMediaflowIdFromFile(FileInterface $file): ?int
    {
        try {
            if ($file instanceof ProcessedFile || $file instanceof FileReference) {
                $file = $file->getOriginalFile();
            }

            $metaDataRepository = GeneralUtility::makeInstance(MetaDataRepository::class);
            $metadata = $metaDataRepository->findByFile($file);

            if ($metadata && isset($metadata['tx_mediaflow_id']) && $metadata['tx_mediaflow_id'] > 0) {
                return (int)$metadata['tx_mediaflow_id'];
            }
        } catch (\Exception $e) {
            $this->logger->debug('Could not get Mediaflow ID from file', [
                'fileUid' => $file->getUid(),
                'exception' => $e->getMessage()
            ]);
        }

        return null;
    }

    /**
     * Report usage to Mediaflow API
     */
    protected function reportUsage(int $mediaflowId, array $usageData): void
    {
        try {
            $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);
            $config = $extensionConfiguration->get('mediaflow');

            if (empty($config['clientId']) || empty($config['clientSecret']) || empty($config['refreshToken'])) {
                return;
            }

            $accessToken = $this->getMediaflowAccessToken($config);
            if (!$accessToken) {
                return;
            }

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => [
                        'Authorization: Bearer ' . $accessToken,
                        'Content-Type: application/json'
                    ],
                    'content' => json_encode($usageData),
                    'timeout' => 10,
                    'ignore_errors' => true
                ]
            ]);

            $this->logger->debug('Usage payload', ['payload' => json_encode($usageData)]);

            $url = 'https://api.mediaflow.com/1/file/' . $mediaflowId . '/usage';
            $result = file_get_contents($url, false, $context);

            $statusLine = $http_response_header[0] ?? 'HTTP/unknown';
            if ($result === false) {
                $this->logger->error('Usage API call failed', ['status' => $statusLine, 'mediaflowId' => $mediaflowId]);
            } else {
                $statusCode = 0;
                if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
                    $statusCode = (int)$m[1];
                }
                if ($statusCode !== 201) {
                    $this->logger->error('Usage API unexpected status', [
                        'statusCode' => $statusCode,
                        'body' => substr($result, 0, 1000),
                        'mediaflowId' => $mediaflowId
                    ]);
                }
            }
        } catch (\Exception $e) {
            $this->logger->error('Usage registration failed', ['exception' => $e, 'mediaflowId' => $mediaflowId]);
        }
    }

    /**
     * Get Mediaflow access token
     */
    protected function getMediaflowAccessToken(array $config): ?string
    {
        try {
            $query = http_build_query([
                'grant_type' => 'refresh_token',
                'client_id' => $config['clientId'],
                'client_secret' => $config['clientSecret'],
                'refresh_token' => $config['refreshToken'],
            ]);

            $response = file_get_contents("https://api.mediaflow.com/1/oauth2/token?$query");
            $data = json_decode($response, true);

            return $data['access_token'] ?? null;
        } catch (\Exception $e) {
            $this->logger->error('Access token retrieval failed', ['exception' => $e]);
            return null;
        }
    }

    /**
     * Get contact string from current backend user
     */
    protected function getContactString(): string
    {
        $contact = 'TYPO3 User';
        try {
            $beUserArray = $GLOBALS['BE_USER']->user ?? null;
            $name = trim($beUserArray['realName'] ?? '');
            $username = trim($beUserArray['username'] ?? '');
            $email = trim($beUserArray['email'] ?? '');
            if ($name !== '') {
                $contact = $name;
            } elseif ($username !== '') {
                $contact = $username;
            } elseif ($email !== '') {
                $contact = $email;
            }
        } catch (\Throwable $t) {}
        return $contact;
    }

    /**
     * Get current site information
     */
    protected function getCurrentSiteInfo(): array
    {
        try {
            $siteFinder = GeneralUtility::makeInstance(SiteFinder::class);
            $sites = $siteFinder->getAllSites();

            if (!empty($sites)) {
                $site = reset($sites);
                $baseUrl = (string)$site->getBase();
                $siteName = $site->getConfiguration()['websiteTitle'] ?? $site->getIdentifier();
            } else {
                $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') .
                          '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
                $siteName = 'TYPO3 Site';
            }

            try {
                $parsedUrl = parse_url($baseUrl);
                $domain = $parsedUrl["scheme"] . "://" . $parsedUrl["host"];
            } catch(\Exception $e) {
                $domain = $baseUrl;
                $this->logger->warning('URL parsing failed. Using baseUrl as domain', ['exception' => $e, 'baseUrl' => $baseUrl]);
            }

            return [
                'baseUrl' => $baseUrl,
                'siteName' => $siteName,
                'domain' => $domain
            ];
        } catch (\Exception $e) {
            return [
                'baseUrl' => 'TYPO3 Backend',
                'siteName' => 'TYPO3 Site',
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Get page title by UID
     */
    protected function getPageTitle(int $pageUid): string
    {
        try {
            $queryBuilder = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Database\ConnectionPool::class)
                ->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll();

            $result = $queryBuilder
                ->select('title')
                ->from('pages')
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, ParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAssociative();

            return $result['title'] ?? 'Page ' . $pageUid;
        } catch (\Exception $e) {
            $this->logger->debug('Could not get page title', ['pageUid' => $pageUid, 'exception' => $e->getMessage()]);
            return 'Page ' . $pageUid;
        }
    }
}

