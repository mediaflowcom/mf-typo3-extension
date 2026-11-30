/**
 * Mediaflow File Field Integration
 * Handles file selection from Mediaflow and integration with TYPO3 file fields
 */

(function() {
    'use strict';

    // Default i18n strings (fallback if not provided via data attributes)
    const defaultI18n = {
        pleaseSaveFirst: 'Please save this content element before adding files from Mediaflow.',
        importingFile: 'Importing file from Mediaflow...',
        fileAdded: 'File added.',
        fileAddedRefreshing: 'File added. Refreshing…',
        importFailed: 'Import failed:',
        containerNotFound: 'Container not found',
        fileSelectorNotLoaded: 'Mediaflow FileSelector library not loaded',
        errorSelectingFile: 'Error selecting file:',
        errorInitializingFileSelector: 'Error initializing file selector:',
        configurationError: 'Configuration error:'
    };

    // Wait for DOM to be ready
    document.addEventListener('DOMContentLoaded', () => {
        initializeMediaflowButtons();
    });

    // Also initialize when TYPO3 reloads inline elements
    if (typeof TYPO3 !== 'undefined' && TYPO3.FormEngine) {
        document.addEventListener('t3-formengine-postinit', () => {
            initializeMediaflowButtons();
        });
    }

    function initializeMediaflowButtons() {
        const buttons = document.querySelectorAll('.t3js-mediaflow-file-selector');

        buttons.forEach(button => {
            // Check if already initialized
            if (button.dataset.mediaflowInitialized === 'true') {
                return;
            }

            button.dataset.mediaflowInitialized = 'true';
            button.addEventListener('click', handleButtonClick);
        });
    }

    function getI18n(button) {
        // Try to parse i18n from the button's data attribute
        try {
            const i18nJson = button.dataset.i18n;
            if (i18nJson) {
                const parsed = JSON.parse(i18nJson);
                return { ...defaultI18n, ...parsed };
            }
        } catch (e) {
            console.warn('Failed to parse i18n data:', e);
        }
        return defaultI18n;
    }

    function handleButtonClick(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const i18n = getI18n(button);

        const fieldIdentifier = button.dataset.fieldIdentifier;
        const fieldName = button.dataset.fieldName;
        const configJson = button.dataset.mediaflowConfig;


        // If the record is new/unsaved, warn before opening selector
        try {
            const ctx = extractRecordContext(fieldName);
            if (ctx && ctx.isNewRecord) {
                showWarning(i18n.pleaseSaveFirst, button);
                return;
            }
        } catch (e) {
            // Ignore context errors; default to opening selector
        }

        try {
            const config = JSON.parse(configJson);
            openMediaflowSelector(fieldIdentifier, fieldName, config, button, i18n);
        } catch (error) {
            console.error('Error parsing Mediaflow config:', error);
            showError(i18n.configurationError + ' ' + error.message, button);
        }
    }

    function openMediaflowSelector(fieldIdentifier, fieldName, config, button, i18n) {
        const containerId = 'mediaflow-container-' + fieldIdentifier;
        const container = document.getElementById(containerId);

        if (!container) {
            console.error('Mediaflow container not found:', containerId);
            showError(i18n.containerNotFound, button);
            return;
        }

        // Show container
        container.style.display = 'block';
        container.innerHTML = ''; // Clear any previous content

        // Check if FileSelector is loaded
        if (typeof FileSelector === 'undefined') {
            showError(i18n.fileSelectorNotLoaded, button);
            container.style.display = 'none';
            return;
        }

        const fileSelectorConfig = {
            auth: 'token',
            client_id: config.clientId,
            client_secret: config.clientSecret,
            refresh_token: config.refreshToken,
            locale: config.locale,

            limitFileType: !!config.allowedFileTypes,
            noCropButton: false,
            allowSelectFormat: false,
            downloadFormat: 'original',
            // permanentURL: !!config.permanentUrls,
            setDescription: true,
            showDoneButton: true,
            showDoneButtonWorkingFlow: true,

            success(data) {
                //console.log('File selected:', data);
                handleFileSelection(data, fieldIdentifier, fieldName, button, container, i18n);
            },

            error(error) {
                console.error('Mediaflow FileSelector error:', error);
                showError(i18n.errorSelectingFile + ' ' + (error.message || 'Unknown error'), button);
                container.style.display = 'none';
            }
        };

        try {
            new FileSelector(containerId, fileSelectorConfig);
        } catch (error) {
            console.error('Error initializing FileSelector:', error);
            showError(i18n.errorInitializingFileSelector + ' ' + error.message, button);
            container.style.display = 'none';
        }
    }

    async function handleFileSelection(fileData, fieldIdentifier, fieldName, button, container, i18n) {
        // Hide the FileSelector container
        container.style.display = 'none';
        container.innerHTML = '';

        // Loading state
        showInfo(i18n.importingFile, button);

        try {
            // Extract record context from field name
            const recordContext = extractRecordContext(fieldName);

            // Import file to TYPO3
            const importData = {
                url: fileData.url,
                filename: fileData.filename,
                id: fileData.id,
                altText: fileData.altText || '',
                name: fileData.name,
                mediaId: fileData.mediaId,
                table: recordContext.table,
                field: recordContext.field,
                recordUid: recordContext.uid,
                description: fileData.description || ''
            };

            const response = await fetch(TYPO3.settings.ajaxUrls.mediaflow_import_file_to_field, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(importData)
            });

            const responseText = await response.text();

            let result;
            try {
                result = JSON.parse(responseText);
            } catch (e) {
                throw new Error('Invalid JSON response: ' + responseText.substring(0, 200));
            }

            if (result.success && result.file) {
                if (!recordContext.isNewRecord) {
                    // Ask FormEngine to insert the new file reference inline, no full reload
                    const inserted = await insertFileReferenceInline(fieldIdentifier, result.file.uid);
                    if (inserted) {
                        showSuccess(i18n.fileAdded, button);
                    } else {
                        // As a fallback, refresh the field area
                        showSuccess(i18n.fileAddedRefreshing, button);
                        await reloadInlineField(fieldIdentifier, fieldName, recordContext);
                    }
                }
            } else {
                throw new Error(result.error || 'Unknown error during import');
            }

        } catch (error) {
            console.error('Error importing file:', error);
            showError(i18n.importFailed + ' ' + error.message, button);
        }
    }

    function extractRecordContext(fieldName) {
        // Field name format: data[tt_content][123][image]
        const match = fieldName.match(/data\[([^\]]+)\]\[([^\]]+)\]\[([^\]]+)\]/);

        if (match) {
            const uidString = match[2];
            // Check if this is a NEW record (format: NEWxxxx)
            const isNewRecord = uidString.startsWith('NEW');

            return {
                table: match[1],
                uid: isNewRecord ? 0 : (parseInt(uidString) || 0),
                field: match[3],
                isNewRecord: isNewRecord,
                newRecordId: isNewRecord ? uidString : null
            };
        }

        return {
            table: 'tt_content',
            uid: 0,
            field: 'image',
            isNewRecord: true,
            newRecordId: null
        };
    }

    function insertFileReferenceInline(fieldIdentifier, fileUid) {
        try {
            if (typeof TYPO3 === 'undefined' || !TYPO3.settings || !TYPO3.settings.ajaxUrls) {
                return false;
            }

            const container = document.getElementById(fieldIdentifier);
            if (!container) {
                return false;
            }

            const objectGroup = container.getAttribute('data-object-group');
            if (!objectGroup) {
                return false;
            }

            const inlineConfig = TYPO3.settings.FormEngineInline && TYPO3.settings.FormEngineInline.config && TYPO3.settings.FormEngineInline.config[objectGroup];
            if (!inlineConfig || !inlineConfig.context) {
                return false;
            }

            const endpoint = TYPO3.settings.ajaxUrls.file_reference_create;
            if (!endpoint) {
                return false;
            }

            const params = new URLSearchParams();
            params.append('ajax[0]', objectGroup);
            params.append('ajax[1]', String(fileUid));
            params.append('ajax[context]', JSON.stringify(inlineConfig.context));

            return fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: params.toString()
            })
                .then(response => response.json())
                .then(json => {
                    try {
                        // Insert new reference HTML into records container
                        const recordsContainer = document.getElementById(fieldIdentifier + '_records');
                        if (recordsContainer && json && typeof json.data === 'string') {
                            recordsContainer.insertAdjacentHTML('beforeend', json.data);
                        }

                        // Update hidden input value with the new reference uid
                        const formFieldName = container.getAttribute('data-form-field');
                        if (formFieldName) {
                            const hiddenInput = container.querySelector('[name="' + formFieldName + '"]');
                            const newUid = json && json.compilerInput && json.compilerInput.uid ? String(json.compilerInput.uid) : '';
                            if (hiddenInput && newUid) {
                                const current = hiddenInput.value ? hiddenInput.value.split(',').filter(Boolean) : [];
                                current.push(newUid);
                                hiddenInput.value = current.join(',');
                                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        }

                        // Reinitialize FormEngine for new DOM
                        if (TYPO3 && TYPO3.FormEngine) {
                            TYPO3.FormEngine.reinitialize && TYPO3.FormEngine.reinitialize();
                        }
                    } catch (err) {
                        console.error('Failed to merge inline result:', err);
                    }
                    return true;
                })
                .catch(err => {
                    console.error('Inline insert failed:', err);
                    return false;
                });
        } catch (e) {
            console.error('Inline insert failed:', e);
            return false;
        }
    }

    async function reloadInlineField(fieldIdentifier, fieldName, recordContext) {
        // Try to use TYPO3's FormEngine inline reloading
        if (typeof TYPO3 !== 'undefined' && TYPO3.FormEngine) {
            try {
                // Build the object prefix for this inline field
                const objectPrefix = recordContext.table + '-' + recordContext.uid + '-' + recordContext.field;

                // Try to trigger inline reload if the API is available
                if (TYPO3.FormEngine.Inline && typeof TYPO3.FormEngine.Inline.reloadRecord === 'function') {
                    // This would reload the entire inline section
                    TYPO3.FormEngine.Inline.reloadRecord(objectPrefix);
                    return;
                }

            } catch (error) {
                console.error('Error reloading inline field:', error);
            }
        }

        // Fallback: reload the entire form area or page
        reloadFormArea();
    }

    function reloadFormArea() {
        // Try to reload just the form content without losing the current tab
        if (typeof TYPO3 !== 'undefined' && TYPO3.Backend && TYPO3.Backend.ContentContainer) {
            try {
                // Get current URL to reload the same form
                const currentUrl = window.location.href;

                // Reload the content area if we're in a module
                if (TYPO3.Backend.ContentContainer.refresh) {
                    TYPO3.Backend.ContentContainer.refresh();
                    return;
                }
            } catch (error) {
                console.error('Error reloading content area:', error);
            }
        }

        // Final fallback: full page reload
        setTimeout(() => {
            window.location.reload();
        }, 1000);
    }


    function showSuccess(message, referenceElement) {
        showMessage(message, 'alert-success', referenceElement);
    }

    function showError(message, referenceElement) {
        showMessage(message, 'alert-danger', referenceElement);
    }

    function showInfo(message, referenceElement) {
        showMessage(message, 'alert-info', referenceElement);
    }

    function showWarning(message, referenceElement) {
        showMessage(message, 'alert-warning', referenceElement);
    }

    function showMessage(message, alertClass, referenceElement) {
        // Remove existing alerts near this button
        const parent = referenceElement.parentNode;
        const existingAlerts = parent.querySelectorAll('.alert');
        existingAlerts.forEach(alert => {
            alert.remove();
        });

        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert ' + alertClass + ' mt-2';
        alertDiv.style.marginTop = '10px';
        alertDiv.textContent = message;

        // Insert after the button
        referenceElement.parentNode.insertBefore(alertDiv, referenceElement.nextSibling);

        // Auto-remove after 5 seconds (except for loading messages)
        if (alertClass !== 'alert-info') {
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }
    }

})();
