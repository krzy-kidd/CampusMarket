import { useEffect, useState } from 'react';
import './RotatingText.css';

const ROTATE_INTERVAL_MS = 2400;

const RotatingText = ({
  words = [],
  className = '',
  ...rest
}) => {
  const [index, setIndex] = useState(0);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    if (paused || words.length < 2) return undefined;
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;

    const timer = window.setInterval(
      () => setIndex((current) => (current + 1) % words.length),
      ROTATE_INTERVAL_MS,
    );

    return () => window.clearInterval(timer);
  }, [paused, words.length]);

  if (words.length === 0) return null;

  const safeIndex = index % words.length;

  const longestWordLength = Math.max(...words.map((word) => word.length));

  return (
    <span
      className={`rotating-text${className ? ` ${className}` : ''}`}
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      style={{ minWidth: `${longestWordLength + 1}ch` }}
      {...rest}
      role="img"
      aria-label={words.join(', ')}
    >
      <span key={safeIndex} className="rotating-text__word" aria-hidden="true">
        {words[safeIndex]}
      </span>
    </span>
  );
};

export default RotatingText;
