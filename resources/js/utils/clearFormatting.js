// Browsers can include HTML inherited from the editor even after removeFormat.
// Only override copy while the cleaned selection is still active.
const pending = new WeakMap();

export function clearFormatting(editor) {
    const selection = window.getSelection();
    if (!editor?.isContentEditable || !selection?.rangeCount || selection.isCollapsed
        || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return;

    editor.focus({ preventScroll: true });
    document.execCommand('removeFormat');
    if (!selection.rangeCount || selection.isCollapsed) return;

    pending.get(editor)?.abort();
    const controller = new AbortController();
    const { signal } = controller;
    pending.set(editor, controller);
    const range = selection.getRangeAt(0).cloneRange();
    const matches = () => selection.rangeCount && !selection.isCollapsed
        && selection.getRangeAt(0).compareBoundaryPoints(Range.START_TO_START, range) === 0
        && selection.getRangeAt(0).compareBoundaryPoints(Range.END_TO_END, range) === 0;

    editor.addEventListener('copy', event => {
        if (!matches() || !event.clipboardData) return;
        event.preventDefault();
        event.clipboardData.setData('text/plain', selection.toString());
    }, { signal });
    for (const type of ['input', 'blur', 'selectstart']) {
        editor.addEventListener(type, () => controller.abort(), { signal });
    }
}
