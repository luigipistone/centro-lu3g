function selectedText(editor) {
    const selection = window.getSelection();
    if (!editor?.isContentEditable || !selection?.rangeCount || selection.isCollapsed
        || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return '';
    return selection.toString();
}

export function clearFormatting(editor) {
    if (!selectedText(editor)) return;
    editor.focus({ preventScroll: true });
    document.execCommand('removeFormat');
}

export function copyPlainText(event, editor) {
    if (!event.clipboardData || !editor?.contains(event.target)) return;
    const text = selectedText(editor);
    if (!text) return;
    event.preventDefault();
    event.clipboardData.clearData();
    event.clipboardData.setData('text/plain', text);
}
