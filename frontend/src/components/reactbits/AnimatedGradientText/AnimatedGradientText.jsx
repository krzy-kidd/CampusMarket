import './AnimatedGradientText.css';

const AnimatedGradientText = ({
  children,
  className = '',
  speed = 8,
  ...rest
}) => (
  <span
    className={`animated-gradient-text${className ? ` ${className}` : ''}`}
    style={{ '--agt-speed': `${speed}s` }}
    {...rest}
  >
    {children}
  </span>
);

export default AnimatedGradientText;
