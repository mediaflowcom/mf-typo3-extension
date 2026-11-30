<?php

declare(strict_types=1);

namespace Mediaflow\Mediaflow\EventListener;

use TYPO3\CMS\Backend\Form\Event\CustomFileControlsEvent;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * Event listener to add "From Mediaflow" button to file fields
 */
final class CustomFileControlsEventListener
{
    public function __construct(
        private readonly PageRenderer $pageRenderer,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly LanguageServiceFactory $languageServiceFactory
    ) {}

    private function translate(string $key): string
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if ($backendUser instanceof BackendUserAuthentication) {
            $languageService = $this->languageServiceFactory->createFromUserPreferences($backendUser);
            return $languageService->sL('LLL:EXT:mediaflow/Resources/Private/Language/locallang.xlf:' . $key) ?: $key;
        }
        return $key;
    }

    public function __invoke(CustomFileControlsEvent $event): void
    {
        try {
            $mediaflowConfig = $this->extensionConfiguration->get('mediaflow');
        } catch (\Exception $e) {
            return;
        }

        // Check if Mediaflow is properly configured
        $hasConfig = !empty($mediaflowConfig['clientId']) &&
                    !empty($mediaflowConfig['clientSecret']) &&
                    !empty($mediaflowConfig['refreshToken']);
        if (!$hasConfig) {
            return;
        }

        // Only show button for image-only fields for now (Media fields need more work)
        $fieldName = method_exists($event, 'getFieldName') ? (string)$event->getFieldName() : '';
        if ($fieldName !== 'image') {
            return;
        }

        $this->loadAssets();

        $formFieldIdentifier = $event->getFormFieldIdentifier();
        $formFieldName = $event->getFormFieldName();

        $buttonHtml = $this->createButtonHtml(
            $formFieldIdentifier,
            $formFieldName,
            $mediaflowConfig
        );

        $event->addControl($buttonHtml, 'mediaflow_selector_' . $formFieldIdentifier);
    }

    private function loadAssets(): void
    {
        $this->pageRenderer->addCssFile('https://mfstatic.com/css/fileselector.css');
        $this->pageRenderer->addJsFooterFile('https://mfstatic.com/js/fileselector.min.js');

        // Fix z-index issues to ensure selector overlays TYPO3 backend correctly
        $this->pageRenderer->addCssInlineBlock(
            'mediaflow-file-selector-styles',
            '
            .mediaflow-file-selector-container {
                position: relative;
                z-index: 10000 !important;
            }
            .mediaflow-file-selector-container > div,
            .mediaflow-file-selector-container iframe {
                position: relative;
                z-index: 10001 !important;
            }
            #mediaflow-container-overlay {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                right: 0 !important;
                bottom: 0 !important;
                background: rgba(0, 0, 0, 0.5) !important;
                z-index: 9999 !important;
                display: none;
            }
            #mediaflow-container-overlay.active {
                display: block !important;
            }
            '
        );

        $this->pageRenderer->addJsFooterFile(
            'EXT:mediaflow/Resources/Public/JavaScript/MediaflowFileFieldIntegration.js'
        );
    }

    private function createButtonHtml(
        string $formFieldIdentifier,
        string $formFieldName,
        array $mediaflowConfig
    ): string {
        $config = json_encode($mediaflowConfig, JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);

        $i18n = [
            'pleaseSaveFirst' => $this->translate('js.pleaseSaveFirst'),
            'importingFile' => $this->translate('js.importingFile'),
            'fileAdded' => $this->translate('js.fileAdded'),
            'fileAddedRefreshing' => $this->translate('js.fileAddedRefreshing'),
            'importFailed' => $this->translate('js.importFailedPrefix'),
            'containerNotFound' => $this->translate('js.containerNotFound'),
            'fileSelectorNotLoaded' => $this->translate('js.fileSelectorLibraryNotLoaded'),
            'errorSelectingFile' => $this->translate('js.errorSelectingFile'),
            'errorInitializingFileSelector' => $this->translate('js.errorInitializingFileSelector'),
            'configurationError' => $this->translate('js.configurationError'),
        ];
        $i18nJson = json_encode($i18n, JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);

        return '
            <button type="button"
                    class="btn btn-default t3js-mediaflow-file-selector"
                    data-field-identifier="' . htmlspecialchars($formFieldIdentifier) . '"
                    data-field-name="' . htmlspecialchars($formFieldName) . '"
                    data-mediaflow-config="' . htmlspecialchars($config) . '"
                    data-i18n="' . htmlspecialchars($i18nJson) . '"
                    title="' . htmlspecialchars($this->translate('button.fromMediaflowTitle')) . '">
                <span class="t3js-icon icon icon-size-small">
                    <span class="icon-markup">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="16" height="16">
                            <path fill="currentColor" d="M8 2a6 6 0 100 12A6 6 0 008 2zm0 1a5 5 0 110 10A5 5 0 018 3zm0 2a3 3 0 100 6 3 3 0 000-6zm0 1a2 2 0 110 4 2 2 0 010-4z"/>
                        </svg>
                    </span>
                </span>
                ' . htmlspecialchars($this->translate('button.fromMediaflow')) . '
            </button>
            <div id="mediaflow-container-' . htmlspecialchars($formFieldIdentifier) . '"
                 class="mediaflow-file-selector-container"
                 style="display: none; min-height: 400px; margin-top: 10px; position: relative; z-index: 10000;">
            </div>
        ';
    }
}

