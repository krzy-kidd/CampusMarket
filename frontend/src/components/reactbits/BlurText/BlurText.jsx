import { Fragment } from 'react';
import { useInViewOnce } from '../useInViewOnce.js';
import './BlurText.css';

const BlurText = ({
  text = '',
  className = '',
  stepDelay = 90,
  ...rest
}) => {
  const [ref, inView] = useInViewOnce();

  const units = text.split(' ');

  return (
    <span
      ref={ref}
      className={`blur-text${inView ? ' is-visible' : ''}${className ? ` ${className}` : ''}`}
      {...rest}
    >
      {units.map((unit, index) => {
        // Whitespace units stay plain text: a space inside an inline-block span
        // would be collapsed and the words would run together.
        if (unit.trim() === '') return <Fragment key={`space-${index}`}> </Fragment>;
        return (
          <Fragment key={`${unit}-${index}`}>
            <span
              className="blur-text__unit"
              style={{ transitionDelay: `${index * stepDelay}ms` }}
            >
              {unit}
            </span>
            {index < units.length - 1 ? ' ' : ''}
          </Fragment>
        );
      })}
    </span>
  );
};

export default BlurText;
