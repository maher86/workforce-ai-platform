type WriteClipboard = ((text: string) => Promise<void>) | undefined;
type NativeShare = ((data: ShareData) => Promise<void>) | undefined;

// Installation is public and reusable; never accept an employee activation URL.
export function publicAppDownloadUrl(
    value: string,
    origin: string,
): string | null {
    try {
        const base = new URL(origin);
        const url = new URL(value, base);
        if (
            !['https:', 'http:'].includes(url.protocol) ||
            (url.protocol === 'http:' && url.origin !== base.origin) ||
            url.pathname !== '/downloads/' ||
            url.search ||
            url.hash ||
            url.username ||
            url.password
        )
            return null;
        return url.href;
    } catch {
        return null;
    }
}

export async function copyAppDownload(url: string, write: WriteClipboard) {
    try {
        if (!write) return 'manual' as const;
        await write(url);
        return 'copied' as const;
    } catch {
        return 'manual' as const;
    }
}

export async function shareAppDownload(
    url: string,
    title: string,
    share: NativeShare,
    write: WriteClipboard,
) {
    if (share) {
        try {
            await share({ title, url });
            return 'shared' as const;
        } catch (error) {
            if (error instanceof Error && error.name === 'AbortError')
                return 'cancelled' as const;
        }
    }
    return copyAppDownload(url, write);
}
