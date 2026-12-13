/**
 * Why the last change to an item failed, shown under its status badge.
 */
export function FailureReason({ message }: { message?: string | null }) {
    if (!message) {
        return null;
    }

    return (
        <p className="mt-1 max-w-sm text-xs break-words text-destructive">
            {message}
        </p>
    );
}
