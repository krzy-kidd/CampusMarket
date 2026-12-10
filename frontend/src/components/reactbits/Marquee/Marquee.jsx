import './Marquee.css';

const Marquee = ({
  children,
  className = '',
  speed = 32,
  ...rest
}) => {
  const group = (hidden) => (
    <div className="marquee__group" aria-hidden={hidden ? 'true' : undefined}>
      {children}
    </div>
  );

  return (
    <div
      className={['marquee', 'marquee--fade', 'marquee--pause', className].filter(Boolean).join(' ')}
      tabIndex={0}
      {...rest}
    >
      <div
        className="marquee__track"
        style={{ '--marquee-duration': `${speed}s` }}
      >
        {group(false)}
        {group(true)}
      </div>
    </div>
  );
};

export default Marquee;
