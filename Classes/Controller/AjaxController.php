<?php

namespace Mediaflow\Mediaflow\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\SiteFinder;
use Mediaflow\Mediaflow\Service\UsageService;

class AjaxController
{
    /** @var LoggerInterface */
    protected $logger;

    /** @var UsageService */
    protected $usageService;

    public function __construct()
    {
        $this->logger = GeneralUtility::makeInstance(LogManager::class)->getLogger('MediaflowExtension');
        $this->usageService = GeneralUtility::makeInstance(UsageService::class);
    }

    public function importFileAction(ServerRequestInterface $request): ResponseInterface
    {

        try {
            $this->logger->info('Import file action invoked');
            $bodyContent = $request->getBody()->getContents();

            $body = json_decode($bodyContent, true);

            $isVideo = isset($body['basetype']) && $body['basetype'] === 'video';

            if ($isVideo) {
                return $this->handleVideoImport($body);
            }

            return $this->handleFileImport($body, $bodyContent);
        } catch (\Exception $e) {
            $this->logger->error('Import file action failed', ['exception' => $e]);
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function importFileToFieldAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $bodyContent = $request->getBody()->getContents();
            $body = json_decode($bodyContent, true);

            if (!$body || !isset($body['url']) || !isset($body['filename'])) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Missing required parameters: url and filename'
                ], 400);
            }

            $fileUrl = $body['url'];
            $originalFilename = $body['filename'];
            $mediaflowId = $body['id'] ?? null;
            $altText = $body['altText'] ?? '';
            $tableName = $body['table'] ?? 'tt_content';
            $fieldName = $body['field'] ?? 'image';
            $recordUid = $body['recordUid'] ?? 0;
            $description = $body['description'] ?? '';

            // Validate allowed file extensions from extension configuration
            try {
                $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);
                $extConfig = $extensionConfiguration->get('mediaflow');
                $allowedList = array_filter(array_map('trim', explode(',', (string)($extConfig['allowedFileTypes'] ?? ''))));
                $allowedList = array_map('strtolower', $allowedList);

                $ext = strtolower((string)pathinfo($originalFilename, PATHINFO_EXTENSION));
                if ($ext === '') {
                    return new JsonResponse([
                        'success' => false,
                        'error' => 'File has no extension and cannot be imported',
                    ], 400);
                }
                if (!empty($allowedList) && !in_array($ext, $allowedList, true)) {
                    return new JsonResponse([
                        'success' => false,
                        'error' => 'File extension "' . $ext . '" is not allowed. Allowed: ' . implode(', ', $allowedList),
                    ], 400);
                }
            } catch (\Throwable $t) {}

            $tempFile = $this->downloadFile($fileUrl);
            if (!$tempFile) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Failed to download file from Mediaflow'
                ], 500);
            }

            $fileObject = $this->importFileToFal($tempFile, $originalFilename, $altText, $mediaflowId, $description);

            if (!$fileObject) {
                if (file_exists($tempFile)) {
                    unlink($tempFile);
                }
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Failed to import file into TYPO3'
                ], 500);
            }

            if (file_exists($tempFile)) {
                unlink($tempFile);
            }

            if ($mediaflowId) {
                $this->usageService->reportFileImported($mediaflowId, $fileObject);
            }

            return new JsonResponse([
                'success' => true,
                'file' => [
                    'uid' => $fileObject->getUid(),
                    'name' => $fileObject->getName(),
                    'identifier' => $fileObject->getIdentifier(),
                    'publicUrl' => $fileObject->getPublicUrl(),
                    'size' => $fileObject->getSize(),
                    'mimeType' => $fileObject->getMimeType(),
                    'extension' => $fileObject->getExtension(),
                    'mediaflowId' => $mediaflowId
                ]
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Import file to field failed', ['exception' => $e]);
            return new JsonResponse([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    protected function handleVideoImport(array $body): ResponseInterface
    {
        if (!isset($body['id'], $body['filename'])) {
            $this->logger->warning('Missing required video parameters');
            return new JsonResponse([
                'success' => false,
                'error' => 'Missing required parameters for video: id and filename'
            ], 400);
        }

        $videoData = [
            'id' => $body['id'],
            'filename' => $body['filename'],
            'name' => $body['name'] ?? $body['filename'],
            'mediaId' => $body['mediaId'] ?? null,
            'embedMethod' => $body['embedMethod'] ?? 'javascript',
            'embedCode' => $body['embedCode'] ?? '',
            'poster' => $body['poster'] ?? '',
            'autoPlay' => $body['autoPlay'] ?? false,
            'startTime' => $body['startTime'] ?? 0,
            'description' => $body['description'] ?? '',
            'filetype' => $body['filetype'] ?? 'mp4'
        ];

        if ($videoData['id']) {
            $this->registerMediaflowVideoUsage($videoData['id']);
        }

        return new JsonResponse([
            'success' => true,
            'video' => [
                'mediaflowId' => $videoData['id'],
                'name' => $videoData['name'],
                'filename' => $videoData['filename'],
                'embedMethod' => $videoData['embedMethod'],
                'embedCode' => $videoData['embedCode'],
                'poster' => $videoData['poster'],
                'autoPlay' => $videoData['autoPlay'],
                'startTime' => $videoData['startTime']
            ]
        ]);
    }

    protected function handleFileImport(array $body, string $bodyContent): ResponseInterface
    {
        if (!isset($body['url'], $body['filename']) || !$body) {
            $this->logger->warning('Missing required parameters for file import', ['body' => $bodyContent]);
            return new JsonResponse([
                'success' => false,
                'error' => 'Missing required parameters: url and filename',
                'debug' => 'Body content: ' . $bodyContent
            ], 400);
        }

        $fileUrl = $body['url'];
        $originalFilename = $body['filename'];
        $mediaflowId = $body['id'] ?? null;
        $altText = $body['altText'] ?? '';
        $description = $body['description'] ?? '';

        $tempFile = $this->downloadFile($fileUrl);
        if (!$tempFile) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Failed to download file from Mediaflow'
            ], 500);
        }

        $fileObject = $this->importFileToFal($tempFile, $originalFilename, $altText, $mediaflowId, $description);

        if (!$fileObject) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
            return new JsonResponse([
                'success' => false,
                'error' => 'Failed to import file into TYPO3'
            ], 500);
        }

        if (file_exists($tempFile)) {
            unlink($tempFile);
        }

        if ($mediaflowId) {
            $this->registerMediaflowUsage($mediaflowId, $fileObject);
        }

        return new JsonResponse([
            'success' => true,
            'file' => [
                'uid' => $fileObject->getUid(),
                'name' => $fileObject->getName(),
                'identifier' => $fileObject->getIdentifier(),
                'publicUrl' => $fileObject->getPublicUrl(),
                'size' => $fileObject->getSize(),
                'mimeType' => $fileObject->getMimeType(),
                'mediaflowId' => $mediaflowId
            ]
        ]);
    }

    protected function downloadFile(string $url): ?string
    {
        try {
            $tempFile = tempnam(sys_get_temp_dir(), 'mediaflow_');

            $context = stream_context_create([
                'http' => [
                    'timeout' => 30,
                    'user_agent' => 'TYPO3-Mediaflow-Extension/1.0'
                ]
            ]);

            $fileContent = file_get_contents($url, false, $context);

            if ($fileContent === false) {
                return null;
            }

            file_put_contents($tempFile, $fileContent);
            return $tempFile;

        } catch (\Exception $e) {
            $this->logger->error('File download failed', ['exception' => $e, 'url' => $url]);
            return null;
        }
    }

    protected function importFileToFal(string $tempFile, string $filename, string $altText = '', ?int $mediaflowId = null, string $description = ''): ?\TYPO3\CMS\Core\Resource\File
    {
        try {
            $storageRepository = GeneralUtility::makeInstance(StorageRepository::class);
            $storage = $storageRepository->getDefaultStorage();

            if (!$storage) {
                return null;
            }

            $rootFolder = $storage->getRootLevelFolder();
            if (!$storage->hasFolderInFolder('mediaflow', $rootFolder)) {
                $storage->createFolder('mediaflow', $rootFolder);
            }
            // Ensure we get the folder under the same root to avoid storage mismatch
            if (method_exists($storage, 'getFolderInFolder')) {
                $folder = $storage->getFolderInFolder('mediaflow', $rootFolder);
            } else {
                $folder = $storage->getFolder($rootFolder->getIdentifier() . 'mediaflow/');
            }

            $fileObject = $storage->addFile(
                $tempFile,
                $folder,
                $filename,
                DuplicationBehavior::RENAME
            );

            if ($fileObject && $mediaflowId) {
                $this->addFileMetadata($fileObject, $altText, $mediaflowId, $description);
            }

            return $fileObject;
        } catch (\Exception $e) {
            $this->logger->error('File import into FAL failed', ['exception' => $e, 'filename' => $filename]);
            return null;
        }
    }

    protected function addFileMetadata(\TYPO3\CMS\Core\Resource\File $file, string $altText = '', ?int $mediaflowId = null, string $description = ''): void
    {
        try {
            $metaDataRepository = GeneralUtility::makeInstance(\TYPO3\CMS\Core\Resource\Index\MetaDataRepository::class);

            $updateData = [];

            if ($altText) {
                $updateData['alternative'] = $altText;
            }

            if ($mediaflowId) {
                $updateData['tx_mediaflow_id'] = $mediaflowId;
            }

            if ($description) {
                $updateData['description'] = $description;
            }

            if (!empty($updateData)) {
                $this->logger->debug('Updating file metadata', [
                    'fileUid' => $file->getUid(),
                    'updateData' => $updateData,
                    'mediaflowId' => $mediaflowId
                ]);
                $metaDataRepository->update($file->getUid(), $updateData);
            }

        } catch (\Exception $e) {
            $this->logger->error('Metadata update failed', ['exception' => $e, 'fileUid' => $file->getUid()]);
        }
    }

    protected function registerMediaflowUsage(int $mediaflowId, \TYPO3\CMS\Core\Resource\File $file): void
    {
        try {
            $this->usageService->reportFileImported($mediaflowId, $file);
        } catch (\Throwable $throwable) {
            $this->logger->error('Usage registration failed', [
                'exception' => $throwable,
                'mediaflowId' => $mediaflowId,
                'fileUid' => $file->getUid(),
            ]);
        }
    }


    protected function registerMediaflowVideoUsage(int $mediaflowId): void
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

            $siteInfo = $this->getCurrentSiteInfo();

            $usageData = [
                'types' => ['web'],
                'date' => date('Y-m-d'),
                'contact' => $this->getContactString(),
                'amount' => '1',
                'project' => 'TYPO3',
                'description' => 'Video embedded into TYPO3',
                'web' => [
                    'page' => $siteInfo['domain'],
                    'pageName' => $siteInfo['siteName']
                ]
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => [
                        'Authorization: Bearer ' . $accessToken,
                        'Content-Type: application/json',
                        'Accept: application/json'
                    ],
                    'content' => json_encode($usageData),
                    'timeout' => 10,
                    'ignore_errors' => true
                ]
            ]);

            $url = 'https://api.mediaflow.com/1/file/' . $mediaflowId . '/usage';
            $result = file_get_contents($url, false, $context);

            if ($result !== false) {
                $statusLine = $http_response_header[0] ?? 'HTTP/unknown';
                $statusCode = 0;
                if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
                    $statusCode = (int)$m[1];
                }
                if ($statusCode !== 201) {
                    $this->logger->error('Video Usage API unexpected status', ['statusCode' => $statusCode, 'body' => substr($result, 0, 1000)]);
                }
            } else {
                $this->logger->error('Video usage API call failed', ['status' => isset($http_response_header[0]) ? $http_response_header[0] : null]);
            }

        } catch (\Exception $e) {
            $this->logger->error('Video usage registration failed', ['exception' => $e, 'mediaflowId' => $mediaflowId]);
        }
    }

    /**
     * Resolve a safe contact string (required by Mediaflow API) from the current BE user.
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
}
