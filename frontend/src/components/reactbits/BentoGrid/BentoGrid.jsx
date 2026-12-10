import './BentoGrid.css';

export function BentoGrid({ children, className = '', ...rest }) {
  return (
    <div className={`bento-grid${className ? ` ${className}` : ''}`} {...rest}>
      {children}
    </div>
  );
}

export function BentoCard({
  as: Tag = 'div',
  children,
  className = '',
  span = 12,
  ...rest
}) {
  return (
    <Tag
      className={`bento-card${className ? ` ${className}` : ''}`}
      style={{ '--bento-span': span }}
      {...rest}
    >
      {children}
    </Tag>
  );
}
