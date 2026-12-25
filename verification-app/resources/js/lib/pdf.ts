/**
 * Prints a PDF without leaving the page: loads it in a hidden frame and
 * opens the browser's print dialog. If the browser won't print from a
 * frame, the PDF opens in a new tab instead, where it can be printed.
 */
export function printPdf(url: string, onDone?: () => void) {
    const frame = document.createElement('iframe');
    frame.title = 'PDF for printing';
    frame.style.cssText =
        'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    frame.src = url;
    frame.onload = () => {
        try {
            frame.contentWindow?.focus();
            frame.contentWindow?.print();
        } catch {
            window.open(url, '_blank', 'noopener');
        }

        onDone?.();
        window.setTimeout(() => frame.remove(), 60_000);
    };
    document.body.appendChild(frame);
}
