document.addEventListener('DOMContentLoaded', () => {
    const configScripts = document.querySelectorAll('script[id^="mediaflow-config-"]');

    configScripts.forEach(configScript => {
        try {
            const config = JSON.parse(configScript.textContent);
            initializeMediaflowSelector(config);
        } catch (error) {
            console.error('Error parsing Mediaflow config:', error);
            console.error('Config script content:', configScript.textContent);
        }
    });

});

function getI18n(selectorContainer) {
    // Read translations from data attributes on the mediaflow-selector container
    return {
        videoSelected: selectorContainer?.dataset?.i18nVideoSelected || 'Video selected:',
        videoCleared: selectorContainer?.dataset?.i18nVideoCleared || 'Video selection cleared',
        errorSelecting: selectorContainer?.dataset?.i18nErrorSelecting || 'Error selecting video:',
        errorInitializing: selectorContainer?.dataset?.i18nErrorInitializing || 'Error initializing video selector:',
        fileSelectorNotLoaded: selectorContainer?.dataset?.i18nFileselectorNotLoaded || 'FileSelector library not loaded'
    };
}

function initializeMediaflowSelector(config) {
    const fieldId = config.fieldId;

    const selectBtn = document.getElementById('select-mediaflow-video-' + fieldId);
    const clearBtn = document.getElementById('clear-mediaflow-video-' + fieldId);
    const container = document.getElementById('mediaflow-container-' + fieldId);
    const hiddenInput = document.getElementById(fieldId);
    const selectorContainer = selectBtn?.closest('.mediaflow-selector');
    const i18n = getI18n(selectorContainer);

    if (!selectBtn || !container || !hiddenInput) {
        console.error('Required elements not found for field:', fieldId);
        console.error('Element IDs expected:');
        console.error('- select button: select-mediaflow-video-' + fieldId);
        console.error('- container: mediaflow-container-' + fieldId);
        console.error('- hidden input: ' + fieldId);
        return;
    }

    selectBtn.addEventListener('click', () => {
        container.style.display = 'block';

        const fileSelectorConfig = {
            auth: 'token',
            client_id: config.clientId,
            client_secret: config.clientSecret,
            refresh_token: config.refreshToken,
            locale: config.locale,
            limitFileType: 'mp4,mov,avi,webm,mkv',

            noCropButton: false,
            allowSelectFormat: false,
            downloadFormat: 'original',
            // permanentURL: !!config.permanentUrls,

            success(data) {
                if (data.basetype === 'video') {
                    handleVideoSelection(data, fieldId, hiddenInput, container, selectBtn, i18n);
                }
            },
            error(error) {
                console.error('FileSelector error:', error);
                showError(i18n.errorSelecting + ' ' + error.message, selectBtn);
            }
        };

        try {
            if (typeof FileSelector === 'undefined') {
                throw new Error(i18n.fileSelectorNotLoaded);
            }

            new FileSelector('mediaflow-container-' + fieldId, fileSelectorConfig);
        } catch (error) {
            console.error('Error initializing FileSelector:', error);
            showError(i18n.errorInitializing + ' ' + error.message, selectBtn);
        }
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            hiddenInput.value = '';
            clearRelatedFields();
            updateDisplayAfterClear(fieldId);
            hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            showSuccess(i18n.videoCleared, selectBtn);
        });
    }
}

function handleVideoSelection(data, fieldId, hiddenInput, container, selectBtn, i18n) {
    hiddenInput.value = data.id;

    updateRelatedFields(data);

    container.style.display = 'none';

    showSuccess(i18n.videoSelected + ' ' + data.filename, selectBtn);
}

function updateRelatedFields(data) {
    const embedCodeField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_embed_code"]') ||
                          document.querySelector('[name*="tx_mediaflow_embed_code"]') ||
                          document.querySelector('#tx_mediaflow_embed_code');

    const embedMethodField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_embed_method"]') ||
                            document.querySelector('[name*="tx_mediaflow_embed_method"]') ||
                            document.querySelector('#tx_mediaflow_embed_method');

    const posterField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_poster"]') ||
                       document.querySelector('[name*="tx_mediaflow_poster"]') ||
                       document.querySelector('#tx_mediaflow_poster');

    console.log('Found fields:', {
        embedCodeField: embedCodeField,
        embedMethodField: embedMethodField,
        posterField: posterField
    });

    let embedCode = data.embedCode || '';
    let embedMethod = data.embedMethod || 'iframe';
    let poster = data.poster || '';

    if (embedCodeField) {
        console.log('Updating embed code field with:', embedCode);
        embedCodeField.value = embedCode;
        embedCodeField.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (embedMethodField) {
        console.log('Updating embed method field with:', embedMethod);
        embedMethodField.value = embedMethod;
        embedMethodField.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (posterField) {
        console.log('Updating poster field with:', poster);
        posterField.value = poster;
        posterField.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function clearRelatedFields() {
    const embedCodeField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_embed_code"]') ||
                          document.querySelector('[name*="tx_mediaflow_embed_code"]') ||
                          document.querySelector('#tx_mediaflow_embed_code');

    const embedMethodField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_embed_method"]') ||
                            document.querySelector('[name*="tx_mediaflow_embed_method"]') ||
                            document.querySelector('#tx_mediaflow_embed_method');

    const posterField = document.querySelector('[data-formengine-input-name*="tx_mediaflow_poster"]') ||
                       document.querySelector('[name*="tx_mediaflow_poster"]') ||
                       document.querySelector('#tx_mediaflow_poster');

    if (embedCodeField) {
        embedCodeField.value = '';
        embedCodeField.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (embedMethodField) {
        embedMethodField.value = '';
        embedMethodField.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (posterField) {
        posterField.value = '';
        posterField.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function updateDisplayAfterClear(fieldId) {
    const currentVideoDisplay = document.querySelector('.current-video');
    if (currentVideoDisplay) {
        currentVideoDisplay.style.display = 'none';
    }

    const clearBtn = document.getElementById('clear-mediaflow-video-' + fieldId);
    if (clearBtn) {
        clearBtn.style.display = 'none';
    }

    const container = document.getElementById('mediaflow-container-' + fieldId);
    if (container) {
        container.style.display = 'none';
    }
}

function showSuccess(message, referenceElement) {
    showMessage(message, 'alert-success', referenceElement);
}

function showError(message, referenceElement) {
    showMessage(message, 'alert-danger', referenceElement);
}

function showMessage(message, alertClass, referenceElement) {
    const existingAlerts = referenceElement.parentNode.querySelectorAll('.alert');
    existingAlerts.forEach(alert => alert.remove());

    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert ' + alertClass + ' mt-2';
    alertDiv.textContent = message;

    referenceElement.parentNode.appendChild(alertDiv);

    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 5000);
}
