<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Type\Map;

return Map::fromEntries([
    // Backend CSP configuration for Mediaflow extension
    Scope::backend(),
    new MutationCollection(
        // Allow scripts from mfstatic.com (Mediaflow CDN)
        new Mutation(
            MutationMode::Extend,
            Directive::ScriptSrc,
            new UriValue('https://mfstatic.com'),
            SourceKeyword::unsafeEval,
        ),

        // Allow stylesheets from mfstatic.com (Mediaflow CDN)
        new Mutation(
            MutationMode::Extend,
            Directive::StyleSrc,
            new UriValue('https://mfstatic.com'),
        ),

        // Allow fonts from Mediaflow domains
        new Mutation(
            MutationMode::Extend,
            Directive::FontSrc,
            new UriValue('https://static.mediaflowpro.com'),
            new UriValue('https://*.mediaflowpro.com'),
        ),

        // Allow connections to Mediaflow domains for API calls
        new Mutation(
            MutationMode::Extend,
            Directive::ConnectSrc,
            new UriValue('https://mfstatic.com'),
            new UriValue('https://*.mediaflow.com'),
            new UriValue('https://*.mediaflowpro.com'),
            new UriValue('https://*.inviewer.se'),
        ),

        // Allow images from Mediaflow domains
        new Mutation(
            MutationMode::Extend,
            Directive::ImgSrc,
            new UriValue('https://mfstatic.com'),
            new UriValue('https://*.mediaflow.com'),
            new UriValue('https://*.mediaflowpro.com'),
            new UriValue('https://*.inviewer.se'),
        ),

        // Allow video frames from Mediaflow domains
        new Mutation(
            MutationMode::Extend,
            Directive::FrameSrc,
            new UriValue('https://*.mediaflow.com'),
            new UriValue('https://*.mediaflowpro.com'),
            new UriValue('https://*.inviewer.se'),
        ),
    ),
]);
