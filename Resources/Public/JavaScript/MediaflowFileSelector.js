document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('mediaflow-container');
    if (!container) {
        console.error('Mediaflow container not found!');
        return;
    }

    // Read translations from data attributes
    const i18n = {
        credentialsNotConfigured: container.dataset.i18nCredentialsNotConfigured || 'Mediaflow credentials not configured. Please configure the extension settings in the TYPO3 backend.',
        checkCdnLinks: container.dataset.i18nCheckCdnLinks || 'FileSelector library not loaded. Please check the CDN links.',
        error: container.dataset.i18nError || 'Error:',
        checkConsoleDetails: container.dataset.i18nCheckConsoleDetails || 'Check console for details. Ensure: 1) Valid credentials, 2) Internet connection, 3) FileSelector library loaded',
        videoNotSupported: container.dataset.i18nVideoNotSupported || 'Video embedding is not supported here.',
        useVideoElement: container.dataset.i18nUseVideoElement || 'Please use the Mediaflow Video special element in the content editor to add videos.',
        fileImportedSuccess: container.dataset.i18nFileImportedSuccess || 'File Imported Successfully!',
        name: container.dataset.i18nName || 'Name:',
        publicUrl: container.dataset.i18nPublicUrl || 'Public URL:',
        viewFile: container.dataset.i18nViewFile || 'View File',
        importFailed: container.dataset.i18nImportFailed || 'Import Failed',
        checkConsoleNotImported: container.dataset.i18nCheckConsoleNotImported || 'Check console for details. File was selected but not imported to TYPO3.'
    };

    const config = {
        clientId: container.dataset.clientId || '',
        clientSecret: container.dataset.clientSecret || '',
        refreshToken: container.dataset.refreshToken || '',
        locale: container.dataset.locale || 'en',
        allowedFileTypes: container.dataset.allowedFileTypes || '',
        // enableCropping: container.dataset.enableCropping === '1',
        // allowFormatSelection: container.dataset.allowFormatSelection === '1',
        // downloadFormat: container.dataset.downloadFormat || '',
        // permanentUrls: container.dataset.permanentUrls === '1'
    };

    let fileSelectorInstance = null;

    const fileSelectorConfig = {
        auth: 'token',
        client_id: config.clientId,
        client_secret: config.clientSecret,
        refresh_token: config.refreshToken,
        locale: config.locale,

        limitFileType: config.allowedFileTypes,
        noCropButton: false, // crop button needs to be here or else the "Use this file" button disappears
        // The following is outcommented as per https://github.com/mediaflowcom/integration-typo3/issues/8#issuecomment-3461609166
        // In here the customer (Mediaflow) states, that the feature should be disabled completely at this point in time.
        // allowSelectFormat: config.enableCropping ? config.allowFormatSelection : false,
        // downloadFormat: config.enableCropping ? config.downloadFormat : 'original',
        allowSelectFormat: false,
        downloadFormat: 'original',
        // permanentURL: config.permanentUrls,
        showDoneButton: true,
        showDoneButtonWorkingFlow: true,
        setDescription: true,

        success(data) {
            console.log('File selected successfully:', data);
            handleFileSelection(data);
        },

        events(eventName, eventData) {
            console.log("Event:", eventName, eventData);
            if(eventName === 'fileSelected') {
                if(!fileSelectorInstance) {
                    console.error("[ERROR]: Cannot disable crop due to the fileSelectorInstance missing.");
                } else {
                    window.setTimeout(() => {
                        if(fileSelectorInstance.cropper) {
                            fileSelectorInstance.cropper.disable();
                        } else {
                            console.warn("[WARNING]: Cannot disable crop due to the cropper missing.");
                        }
                    }, 250);
                }
            }
        }
    };

    const openButton = document.getElementById('open-file-selector');
    if (openButton) {
        openButton.addEventListener('click', () => {
            try {
                if (!fileSelectorConfig.client_id || !fileSelectorConfig.client_secret || !fileSelectorConfig.refresh_token) {
                    throw new Error(i18n.credentialsNotConfigured);
                }

                if (typeof FileSelector === 'undefined') {
                    throw new Error(i18n.checkCdnLinks);
                }

                fileSelectorInstance = new FileSelector('mediaflow-container', fileSelectorConfig);

            } catch (error) {
                console.error('Error initializing FileSelector:', error);

                const errorDiv = document.createElement('div');
                errorDiv.className = 'alert alert-danger mt-2';
                errorDiv.innerHTML = '<strong>❌ ' + i18n.error + '</strong> ' + escapeHtml(error.message) +
                    '<br><small>' + escapeHtml(i18n.checkConsoleDetails) + '</small>';

                const container = document.getElementById('mediaflow-container');
                if (container) {
                    container.insertBefore(errorDiv, container.firstChild);
                }
            }
        });
    } else {
        console.error('Button #open-file-selector not found!');
    }

    function handleFileSelection(fileData) {
        // Disallow video embedding here. Guide users to the video element instead
        const isVideo = fileData.basetype === 'video' ||
                       (fileData.filetype && ['mp4', 'mov', 'avi', 'webm', 'mkv'].includes(fileData.filetype.toLowerCase()));

        if (isVideo) {
            // Close the FileSelector overlay first so the warning message is visible
            removeFileSelector();

            const selectedFilesElement = document.getElementById('selected-files');
            if (selectedFilesElement) {
                selectedFilesElement.innerHTML =
                    '<div class="alert alert-warning">' +
                    '<h5>' + escapeHtml(i18n.videoNotSupported) + '</h5>' +
                    escapeHtml(i18n.useVideoElement) +
                    '</div>';
            }
            return;
        }

        importFileToTYPO3(fileData);
    }

    async function importFileToTYPO3(fileData) {
        console.log('Importing file to TYPO3:', fileData);

        const selectedFilesElement = document.getElementById('selected-files');

        try {
            const importData = {
                url: fileData.url,
                filename: fileData.filename,
                id: fileData.id,
                altText: fileData.altText || '',
                name: fileData.name,
                mediaId: fileData.mediaId,
                description: fileData.description || ''
            };

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const response = await fetch(TYPO3.settings.ajaxUrls.mediaflow_import_file, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(importData)
            });

            const responseText = await response.text();

            let result;
            try {
                result = JSON.parse(responseText);
            } catch (e) {
                throw new Error('Server returned invalid JSON. Response: ' + responseText.substring(0, 200) + '...');
            }

            if (result.success) {
                selectedFilesElement.innerHTML =
                    '<div class="alert alert-success">' +
                    '<h5>✅ ' + escapeHtml(i18n.fileImportedSuccess) + '</h5>' +
                    '<strong>' + escapeHtml(i18n.name) + '</strong> <span id="mf-imported-filename"></span><br>' +
                    '<strong>' + escapeHtml(i18n.publicUrl) + '</strong> <a href="' + escapeHtml(result.file.publicUrl) + '" target="_blank">' + escapeHtml(i18n.viewFile) + '</a>' +
                    '</div>';
                const importedFilenameSpan = document.getElementById('mf-imported-filename');
                if (importedFilenameSpan) {
                    importedFilenameSpan.textContent = result.file.name;
                }

                console.log('File imported successfully:', result.file);

                removeFileSelector();

            } else {
                throw new Error(result.error || 'Unknown error occurred');
            }

        } catch (error) {
            console.error('Error importing file:', error);

            selectedFilesElement.innerHTML =
                '<div class="alert alert-danger">' +
                '<h5>❌ ' + escapeHtml(i18n.importFailed) + '</h5>' +
                '<strong>' + escapeHtml(i18n.error) + '</strong> ' + escapeHtml(error.message) +
                '<br><small>' + escapeHtml(i18n.checkConsoleNotImported) + '</small>' +
                '</div>';
        }
    }

    function removeFileSelector() {
        const container = document.getElementById('mediaflow-container');
        if (container) {
            container.innerHTML = '';
        }
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

});
