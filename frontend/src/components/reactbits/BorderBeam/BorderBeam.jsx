import './BorderBeam.css';

const BorderBeam = ({
  className = '',
  size = 180,
  duration = 12,
  delay = 0,
  colorFrom = '#ff7796',
  colorTo = '#ffda58',
  ...rest
}) => (
  <span
    aria-hidden="true"
    className={`border-beam${className ? ` ${className}` : ''}`}
    style={{
      '--beam-size': `${size}px`,
      '--beam-duration': `${duration}s`,
      '--beam-delay': `${-delay}s`,
      '--beam-from': colorFrom,
      '--beam-to': colorTo,
    }}
    {...rest}
  />
);

export default BorderBeam;
