import { useInViewOnce } from '../useInViewOnce.js';
import './ScrollReveal.css';

const ScrollReveal = ({
  as: Tag = 'div',
  className = '',
  children,
  ...rest
}) => {
  const [ref, visible] = useInViewOnce({
    threshold: 0.08,
    rootMargin: '0px 0px -40px 0px',
    fallbackMs: 2500,
  });

  return (
    <Tag
      ref={ref}
      className={`scroll-reveal${visible ? ' is-visible' : ''}${className ? ` ${className}` : ''}`}
      {...rest}
    >
      {children}
    </Tag>
  );
};

export default ScrollReveal;
