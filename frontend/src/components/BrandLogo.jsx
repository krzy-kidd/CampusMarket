import logo from '../assets/images/Screenshot 2026-12-10 025753.png'

export default function BrandLogo({ className = '', alt = 'RECREO', ...props }) {
  return <img {...props} className={`brand-logo ${className}`.trim()} src={logo} alt={alt} />
}
