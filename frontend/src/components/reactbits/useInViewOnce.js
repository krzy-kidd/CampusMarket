import { useEffect, useRef, useState } from 'react';

const prefersReducedMotion = () =>
  typeof window !== 'undefined'
  && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const hasIntersectionObserver = () =>
  typeof window !== 'undefined' && 'IntersectionObserver' in window;

/**
 * Reveals an element the first time it scrolls into view. Reduced-motion
 * users and browsers without IntersectionObserver start revealed, and a
 * fallback timer guarantees content is never left hidden if the observer
 * misses a tall section.
 */
export function useInViewOnce({ threshold = 0.15, rootMargin, fallbackMs = 2000 } = {}) {
  const ref = useRef(null);
  const [inView, setInView] = useState(
    () => prefersReducedMotion() || !hasIntersectionObserver(),
  );

  useEffect(() => {
    const element = ref.current;
    if (!element || inView || !hasIntersectionObserver()) return undefined;

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setInView(true);
          observer.disconnect();
        }
      },
      { threshold, rootMargin },
    );
    observer.observe(element);
    const fallback = window.setTimeout(() => setInView(true), fallbackMs);

    return () => {
      observer.disconnect();
      window.clearTimeout(fallback);
    };
  }, [fallbackMs, inView, rootMargin, threshold]);

  return [ref, inView];
}
