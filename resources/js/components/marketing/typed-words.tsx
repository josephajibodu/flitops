import { useEffect, useState, useSyncExternalStore } from 'react';

const typingDelay = 75;
const deletingDelay = 40;
const holdDelay = 1800;
const reducedMotionQuery = '(prefers-reduced-motion: reduce)';

/** Whether the visitor's device asks for less motion, kept up to date. */
function usePrefersReducedMotion(): boolean {
    return useSyncExternalStore(
        (onChange) => {
            const query = window.matchMedia(reducedMotionQuery);
            query.addEventListener('change', onChange);

            return () => query.removeEventListener('change', onChange);
        },
        () => window.matchMedia(reducedMotionQuery).matches,
        () => true,
    );
}

/**
 * Types each phrase out, holds it, deletes it, and moves on to the next,
 * with a blinking caret. Screen readers get the first phrase as plain text,
 * and visitors who ask for reduced motion see it without the animation.
 */
export default function TypedWords({ words }: { words: string[] }) {
    const isAnimated = !usePrefersReducedMotion();
    const [typing, setTyping] = useState({
        wordIndex: 0,
        length: words[0].length,
        isDeleting: false,
    });

    useEffect(() => {
        if (!isAnimated) {
            return;
        }

        const { wordIndex, length, isDeleting } = typing;
        const isWhole = length === words[wordIndex].length;

        const delay =
            !isDeleting && isWhole
                ? holdDelay
                : isDeleting
                  ? deletingDelay
                  : typingDelay;

        const timer = setTimeout(() => {
            if (!isDeleting && isWhole) {
                setTyping({ wordIndex, length, isDeleting: true });
            } else if (isDeleting && length === 0) {
                setTyping({
                    wordIndex: (wordIndex + 1) % words.length,
                    length: 0,
                    isDeleting: false,
                });
            } else {
                setTyping({
                    wordIndex,
                    length: length + (isDeleting ? -1 : 1),
                    isDeleting,
                });
            }
        }, delay);

        return () => clearTimeout(timer);
    }, [isAnimated, typing, words]);

    const shown = isAnimated
        ? words[typing.wordIndex].slice(0, typing.length)
        : words[0];

    return (
        <>
            <span className="sr-only">{words[0]}</span>
            <span aria-hidden="true">
                {shown}
                {isAnimated && (
                    <span className="ml-0.5 inline-block h-[0.85em] w-[0.06em] translate-y-[0.08em] animate-caret-blink bg-current" />
                )}
            </span>
        </>
    );
}
