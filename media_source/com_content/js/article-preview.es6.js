/**
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

(() => {
  'use strict';

  const onBoot = () => {
    // The preview is opened in Joomla's administrator modal. Put the share controls
    // in that modal's header rather than adding anything to the frontend article.
    if (window.parent === window) {
      return;
    }

    let parentDocument;

    try {
      if (window.parent.location.origin !== window.location.origin) {
        return;
      }

      parentDocument = window.parent.document;
    } catch (error) {
      return;
    }

    const header = parentDocument.querySelector('.joomla-modal .modal-header');

    if (!header || header.querySelector('.article-preview-share')) {
      return;
    }

    const strings = {
      copy: "COM_CONTENT_PREVIEW_COPY",
      copied: "COM_CONTENT_PREVIEW_COPIED",
      failed: "COM_CONTENT_PREVIEW_COPY_FAILED",
    };

    const style = parentDocument.createElement('style');
    style.textContent = `
      .joomla-modal .modal-header {
        position: relative;
      }
      .joomla-modal .article-preview-share {
        align-items: center;
        display: flex;
        flex: 0 0 auto;
        margin: 0 !important;
        position: absolute;
        inset-inline-end: 3.5rem;
        top: 50%;
        transform: translateY(-50%);
        width: auto;
      }
      .article-preview-share__status {
        clip: rect(0, 0, 0, 0);
        clip-path: inset(50%);
        height: 1px;
        overflow: hidden;
        position: absolute;
        white-space: nowrap;
        width: 1px;
      }
    `;
    parentDocument.head.appendChild(style);

    const container = parentDocument.createElement('div');
    container.className = 'article-preview-share';

    const copyButton = parentDocument.createElement('button');
    copyButton.className = 'btn btn-primary btn-sm';
    copyButton.type = 'button';
    copyButton.textContent = Joomla.Text._(strings.copy);

    const status = parentDocument.createElement('span');
    status.className = 'article-preview-share__status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');

    copyButton.addEventListener('click', async () => {
      const parentWindow = parentDocument.defaultView;
      const previewUrl = window.location.href;
      let copied = false;

      try {
        if (parentWindow.navigator.clipboard && parentWindow.isSecureContext) {
          try {
            await parentWindow.navigator.clipboard.writeText(previewUrl);
            copied = true;
          } catch (error) {
            // Clipboard access can be denied. Try the document copy fallback.
          }
        }

        if (!copied) {
          const temporaryField = parentDocument.createElement('textarea');
          temporaryField.value = previewUrl;
          temporaryField.setAttribute('readonly', '');
          temporaryField.style.position = 'fixed';
          temporaryField.style.insetInlineStart = '-9999px';
          parentDocument.body.appendChild(temporaryField);

          try {
            parentWindow.focus();
            temporaryField.focus();
            temporaryField.select();
            temporaryField.setSelectionRange(0, temporaryField.value.length);
            copied = parentDocument.execCommand('copy');
          } finally {
            temporaryField.remove();
          }
        }

        if (!copied) {
          throw new Error('Copy command failed');
        }

        copyButton.textContent = Joomla.Text._(strings.copied);
        status.textContent = Joomla.Text._(strings.copied);
      } catch (error) {
        copyButton.textContent = Joomla.Text._(strings.failed);
        status.textContent = Joomla.Text._(strings.failed);
      }
    });

    container.append(copyButton, status);

    const closeButton = header.querySelector('[data-bs-dismiss="modal"]');

    if (closeButton) {
      header.insertBefore(container, closeButton);
    } else {
      header.appendChild(container);
    }
  };

  document.addEventListener('DOMContentLoaded', onBoot);
})();
