<?php

declare(strict_types=1);

namespace Mediaflow\Mediaflow\FormEngine;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Form\Element\AbstractFormElement;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

class MediaflowVideoSelectElement extends AbstractFormElement
{
    public function __construct(
        private readonly ViewFactoryInterface $viewFactory,
    ) {}

    public function render(): array
    {
        $result = $this->initializeResultArray();

        $parameterArray = $this->data['parameterArray'];
        $itemValue = $parameterArray['itemFormElValue'] ?? '';

        $fieldName = $parameterArray['itemFormElName'] ?? '';
        $fieldId = $parameterArray['itemFormElID'] ?? '';

        if (empty($fieldId)) {
            $possibleFieldId = $this->data['fieldName'] ?? null;
            if ($possibleFieldId) {
                $fieldId = str_replace(['[', ']'], ['_', ''], $possibleFieldId);
            } else {
                $fieldId = 'mediaflow_' . uniqid();
            }
        }

        $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);
        $mediaflowConfig = $extensionConfiguration->get('mediaflow');

        $hasConfig = !empty($mediaflowConfig['clientId']) &&
                    !empty($mediaflowConfig['clientSecret']) &&
                    !empty($mediaflowConfig['refreshToken']);

        $this->addRequiredAssets();

        /** @var ServerRequestInterface $request */
        $request = $this->data['request'];

        $viewFactoryData = new ViewFactoryData(
            templateRootPaths: ['EXT:mediaflow/Resources/Private/Templates'],
            partialRootPaths: ['EXT:mediaflow/Resources/Private/Partials'],
            layoutRootPaths: ['EXT:mediaflow/Resources/Private/Layouts'],
            request: $request,
        );
        $view = $this->viewFactory->create($viewFactoryData);

        $jsConfig = json_encode(array_merge(
            ['fieldId' => (string)$fieldId],
            $mediaflowConfig
        ));

        $view->assignMultiple([
            'hasConfig' => $hasConfig,
            'itemValue' => (string)$itemValue,
            'fieldName' => (string)$fieldName,
            'fieldId' => (string)$fieldId,
            'jsConfig' => $jsConfig,
        ]);

        $result['html'] = $view->render('FormEngine/MediaflowVideoSelectElement');
        return $result;
    }

    protected function addRequiredAssets(): void
    {
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);

        $pageRenderer->addCssFile('https://mfstatic.com/css/fileselector.css');
        $pageRenderer->addJsFooterFile('https://mfstatic.com/js/fileselector.min.js');

        $pageRenderer->addJsFooterFile(
            GeneralUtility::getFileAbsFileName('EXT:mediaflow/Resources/Public/JavaScript/MediaflowVideoSelectElement.js')
        );
    }
}
