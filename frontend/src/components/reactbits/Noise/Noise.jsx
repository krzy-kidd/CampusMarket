import './Noise.css';

const Noise = ({ className = '', ...rest }) => (
  <span
    aria-hidden="true"
    className={`noise-layer${className ? ` ${className}` : ''}`}
    style={{ '--noise-opacity': 0.05 }}
    {...rest}
  />
);

export default Noise;
