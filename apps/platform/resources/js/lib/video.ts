export const VIDEO_MAX_BYTES = 50 * 1024 * 1024;
export const VIDEO_MAX_SECONDS = 60;

export type VideoAsset = {
    id: number;
    media_id: number;
    kind: string;
    offset_seconds: number;
};
export type VideoItem = {
    name: string;
    kind: 'part' | 'consumable' | 'tool' | 'unclear';
    evidence_ids: string[];
    quantity: string | null;
    quantity_quote: string | null;
    status:
        | 'visible'
        | 'mentioned'
        | 'planned'
        | 'reported_use'
        | 'reported_removal'
        | 'unclear';
    action_quote: string | null;
    notes: string;
};

export function validateVideoFile(file: File): void {
    if (
        !file.size ||
        file.size > VIDEO_MAX_BYTES ||
        !(
            [
                'video/mp4',
                'video/webm',
                'video/quicktime',
                'video/3gpp',
            ].includes(file.type) || /\.(mp4|webm|mov|3gp)$/i.test(file.name)
        )
    ) {
        throw new Error(
            'استخدم فيديو حتى دقيقة و50MB و1080p بصيغة MP4 أو WebM أو MOV. [VIDEO-FILE]',
        );
    }
}

export function videoTime(seconds: number): string {
    const value = Number.isFinite(seconds)
        ? Math.max(0, Math.floor(seconds))
        : 0;
    return `${Math.floor(value / 60)
        .toString()
        .padStart(2, '0')}:${(value % 60).toString().padStart(2, '0')}`;
}
