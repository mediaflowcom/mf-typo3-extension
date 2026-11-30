<?php

namespace Mediaflow\Mediaflow\Controller;

use TYPO3\CMS\Backend\Attribute\AsController;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;

use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

#[AsController]
final readonly class MediaflowController {

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private IconFactory $iconFactory,
        private PageRenderer $pageRenderer,
        private ExtensionConfiguration $extensionConfiguration,
        private LanguageServiceFactory $languageServiceFactory
    ) {}

    protected function translate(string $key): string
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($this->getBackendUser());
        return $languageService->sL('LLL:EXT:mediaflow/Resources/Private/Language/locallang.xlf:' . $key) ?: $key;
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface {
        $allowedOptions = [
            "function" => [
                "mediaflow" => "MEDIAFLOW",
            ]
        ];

        $moduleData = $request->getAttribute("moduleData");
        if($moduleData->cleanUp($allowedOptions)) {
            $this->getBackendUser()->pushModuleData($moduleData->getModuleIdentifier(), $moduleData->toArray());
        }

        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $this->setUpDocHeader($request, $moduleTemplate);

        $title = $this->translate('module.pageTitle');

        $moduleTemplate->setTitle($title, $this->translate('module.pageSubtitle'));
        return $this->mediaflowFunction($moduleTemplate, $request);
    }

    protected function setUpDocHeader(ServerRequestInterface $request, ModuleTemplate $view): void {
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $list = $buttonBar->makeLinkButton()
            ->setHref("#")
            ->setTitle($this->translate('module.fileSelectorTitle'))
            ->setShowLabelText(true)
            ->setIcon($this->iconFactory->getIcon('actions-extension-import', IconSize::SMALL));
        $buttonBar->addButton($list, ButtonBar::BUTTON_POSITION_LEFT, 1);
    }

    protected function mediaflowFunction(ModuleTemplate $view, ServerRequestInterface $request): ResponseInterface {
        $this->includeMediaflowAssets();
        $config = $this->getExtensionConfiguration();

        $view->assignMultiple([
            'title' => $this->translate('module.fileSelectorTitle'),
            'content' => '<p>' . htmlspecialchars($this->translate('module.fileSelectorContent')) . '</p>',
            'config' => $config,
        ]);

        return $view->renderResponse("MediaflowExtension/MediaflowFileSelector");
    }

    protected function includeMediaflowAssets(): void {
        $this->pageRenderer->addCssFile(
            file: 'https://mfstatic.com/css/fileselector.css',
            compress: false,
            excludeFromConcatenation: true
        );

        $this->pageRenderer->addJsFooterFile(
            file: 'https://mfstatic.com/js/fileselector.min.js',
            compress: false,
            excludeFromConcatenation: true
        );

        $this->pageRenderer->addJsFooterFile(
            file: GeneralUtility::getFileAbsFileName('EXT:mediaflow/Resources/Public/JavaScript/MediaflowFileSelector.js'),
            compress: false,
            excludeFromConcatenation: true
        );
    }

    protected function getBackendUser(): BackendUserAuthentication {
        return $GLOBALS['BE_USER'];
    }

    protected function getExtensionConfiguration(): array {
        $config = $this->extensionConfiguration->get('mediaflow');

        return [
            'clientId' => $config['clientId'],
            'clientSecret' => $config['clientSecret'],
            'refreshToken' => $config['refreshToken'],
            'locale' => $config['locale'],
            'allowedFileTypes' => $config['allowedFileTypes'],
            // 'enableCropping' => !empty($config['enableCropping']),
            // 'allowFormatSelection' => !empty($config['allowFormatSelection']),
            // 'downloadFormat' => $config['downloadFormat'],
            // 'permanentUrls' => !empty($config['permanentUrls']),
        ];
    }
}

