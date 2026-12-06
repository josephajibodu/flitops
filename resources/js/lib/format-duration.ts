/** Turn a number of seconds into a short label such as "45s" or "2m 5s". */
export function formatDuration(totalSeconds: number): string {
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;

    if (minutes === 0) {
        return `${seconds}s`;
    }

    return seconds === 0 ? `${minutes}m` : `${minutes}m ${seconds}s`;
}
