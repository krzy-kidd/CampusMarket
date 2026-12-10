import { useCallback, useEffect, useRef, useState } from 'react';
import './ClickSpark.css';

let nextBurstId = 0;

const SPARK_SIZE = 10;
const SPARK_COUNT = 8;
const SPARK_DURATION_MS = 500;

const ClickSpark = ({
  children,
  className = '',
  sparkColor = '#a71930',
  sparkRadius = 18,
  ...rest
}) => {
  const [bursts, setBursts] = useState([]);
  const timersRef = useRef(new Set());

  useEffect(() => {
    const timers = timersRef.current;
    return () => {
      timers.forEach((timer) => window.clearTimeout(timer));
      timers.clear();
    };
  }, []);

  const onPointerDown = useCallback(
    (event) => {
      if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0)) return;
      if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

      const rect = event.currentTarget.getBoundingClientRect();
      const id = nextBurstId++;
      const burst = {
        id,
        x: event.clientX - rect.left,
        y: event.clientY - rect.top,
      };
      setBursts((current) => [...current.slice(-3), burst]);

      const timer = window.setTimeout(() => {
        setBursts((current) => current.filter((item) => item.id !== id));
        timersRef.current.delete(timer);
      }, SPARK_DURATION_MS + 60);
      timersRef.current.add(timer);
    },
    [],
  );

  return (
    <span
      className={`click-spark${className ? ` ${className}` : ''}`}
      onPointerDown={onPointerDown}
      {...rest}
    >
      {children}
      {bursts.map((burst) => (
        <span key={burst.id} className="click-spark__burst" aria-hidden="true">
          {Array.from({ length: SPARK_COUNT }, (_, index) => (
            <i
              key={index}
              className="click-spark__line"
              style={{
                left: burst.x,
                top: burst.y,
                width: SPARK_SIZE,
                backgroundColor: sparkColor,
                '--spark-angle': `${(360 / SPARK_COUNT) * index}deg`,
                '--spark-radius': `${sparkRadius}px`,
                '--spark-duration': `${SPARK_DURATION_MS}ms`,
              }}
            />
          ))}
        </span>
      ))}
    </span>
  );
};

export default ClickSpark;
