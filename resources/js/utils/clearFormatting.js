function selectedText(editor) {
    const selection = window.getSelection();
    if (!editor?.isContentEditable || !selection?.rangeCount || selection.isCollapsed
        || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return '';
    return selection.toString();
}

export function clearFormatting(editor) {
    const text = selectedText(editor);
    if (!text) return;
    const wholeField = text === editor.innerText && !editor.querySelector('img, video, audio, table, [contenteditable="false"]');
    editor.focus({ preventScroll: true });
    document.execCommand('removeFormat');

    // Chromium can retain a block's CSS class after removing inline formatting.
    // Never rewrite a partial selection or non-text content.
    if (wholeField && editor.querySelector('[class], [color], [style*="color"]')) {
        editor.innerText = text;
        window.getSelection().selectAllChildren(editor);
        editor.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

export function copyPlainText(event, editor) {
    if (!event.clipboardData) return;
    const text = selectedText(editor);
    if (!text) return;
    event.preventDefault();
    event.clipboardData.clearData();
    event.clipboardData.setData('text/plain', text);
}

export function pastePlainText(event, editor) {
    if (!editor?.isContentEditable || !editor.contains(event.target) || !event.clipboardData) return;
    const text = event.clipboardData.getData('text/plain');
    if (!text || event.clipboardData.files.length) return;
    const selection = window.getSelection();
    if (!selection?.rangeCount || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return;
    event.preventDefault();
    document.execCommand('insertText', false, text.replace(/\r\n?/g, '\n'));
}
