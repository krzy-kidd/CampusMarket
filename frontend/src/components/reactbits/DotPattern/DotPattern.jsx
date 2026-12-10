import { useId } from 'react';
import './DotPattern.css';

const DotPattern = ({
  width = 18,
  height = 18,
  radius = 1,
  className = '',
  ...rest
}) => {
  const rawId = useId();
  const id = `dot-pattern-${rawId.replace(/[^a-zA-Z0-9_-]/g, '')}`;

  return (
    <svg
      aria-hidden="true"
      className={`dot-pattern${className ? ` ${className}` : ''}`}
      {...rest}
    >
      <defs>
        <pattern
          id={id}
          width={width}
          height={height}
          patternUnits="userSpaceOnUse"
          patternContentUnits="userSpaceOnUse"
        >
          <circle cx={1} cy={1} r={radius} fill="currentColor" />
        </pattern>
      </defs>
      <rect width="100%" height="100%" fill={`url(#${id})`} />
    </svg>
  );
};

export default DotPattern;
