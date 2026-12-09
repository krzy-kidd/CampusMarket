import { Link, useOutletContext } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Badge, Button, Card } from '../components/ui.jsx'
import campusPhoto from '../assets/images/images-16.jpg'
import Aurora from '../components/reactbits/Aurora/Aurora.jsx'
import SpotlightCard from '../components/reactbits/SpotlightCard/SpotlightCard.jsx'
import ShinyText from '../components/reactbits/ShinyText/ShinyText.jsx'
import Magnet from '../components/reactbits/Magnet/Magnet.jsx'

export default function HomePage() {
  const { adminPreview = false } = useOutletContext() || {}

  return (
    <main className="landing-page landing-home">
      {adminPreview && (
        <p className="account-notice" role="status">
          Admin preview: public student pages only. Account and marketplace actions are unavailable.
        </p>
      )}
      <section className="landing-hero">
        <Aurora
          className="landing-hero-aurora"
          colorStops={['#ff7796', '#ffda58', '#a9e4fb']}
          amplitude={0.8}
          blend={0.6}
          speed={0.6}
          height={0.5}
          glow={0.5}
          opacity={0.5}
          lightMode
        />
        <div className="landing-hero-inner">
          <div className="landing-hero-copy">
            <Badge variant="danger" className="landing-label">
              <ShinyText text="WMSU STUDENT MARKETPLACE" color="#ffffff" shineColor="#ffe3e9" speed={3} />
            </Badge>
            <h1>Buy and Sell Within Your <span>Campus Community.</span></h1>
            <p>
              Discover affordable student essentials and sell items you no
              longer need—all with verified WMSU students.
            </p>
            <div className="landing-actions">
              <Button to="/marketplace">Browse marketplace <span aria-hidden="true">→</span></Button>
              {!adminPreview && <Button to="/register" variant="secondary">Create account</Button>}
            </div>
          </div>
          <div className="landing-campus-visual" aria-hidden="true">
            <img className="landing-campus-image" src={campusPhoto} alt="" />
            <div className="landing-campus-caption">
              <Magnet
                wrapperClassName="landing-caption-magnet"
                padding={70}
                magnetStrength={1.6}
                maxOffset={8}
                tilt={10}
                scale={1.04}
              >
                <BrandLogo className="landing-caption-mark" alt="" aria-hidden="true" />
              </Magnet>
              <span><strong>Made for campus.</strong><small>Buy, sell, connect.</small></span>
            </div>
          </div>
        </div>
      </section>
      <section className="landing-proof-row" aria-label="Marketplace highlights">
        <div><span aria-hidden="true">✓</span><strong>Verified students</strong><small>A safer campus marketplace</small></div>
        <div><span aria-hidden="true">₱</span><strong>Fixed prices</strong><small>Clear and straightforward</small></div>
        <div><span aria-hidden="true">⌖</span><strong>Meet on campus</strong><small>Built around the WMSU community</small></div>
      </section>
      <section className="landing-section">
        <div className="landing-section-heading" id="how-it-works">
          <p className="landing-eyebrow">Get started</p>
          <h2>Campus selling, made simple.</h2>
        </div>
        <div className="landing-steps">
          <Card as="article" className="landing-step">
            <span>01</span>
            <h3>Verify your account</h3>
            <p>Sign up with your WMSU email and submit your COR for the current academic year.</p>
          </Card>
          <Card as="article" className="landing-step">
            <span>02</span>
            <h3>Browse or list</h3>
            <p>Explore campus items, or publish a fixed-price listing after verification.</p>
          </Card>
          <Card as="article" className="landing-step">
            <span>03</span>
            <h3>Find what you need</h3>
            <p>Discover books, school supplies, electronics, and more from the WMSU community.</p>
          </Card>
        </div>
      </section>
      <section className="landing-categories">
        <div className="landing-section-heading" id="categories">
          <p className="landing-eyebrow">Explore</p>
          <h2>Shop by category</h2>
        </div>
        <div className="landing-category-list">
          {[
            'Textbooks and Educational Materials',
            'Electronics and Gadgets',
            'Clothing and Accessories',
            'Dormitory Essentials',
            'School Supplies',
          ].map((category) => (
            <SpotlightCard
              key={category}
              className="landing-category-spotlight"
              theme="light"
              spotlightColor="rgba(216, 50, 88, 0.28)"
              intensity={0.32}
              spotlightSize={170}
              borderGlow={0.24}
            >
              <Link to="/marketplace" className="landing-category">
                <span>{category}</span>
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                  <path d="M4 10h11m-4-4 4 4-4 4" />
                </svg>
              </Link>
            </SpotlightCard>
          ))}
        </div>
        <Link className="landing-text-link" to="/marketplace">See the marketplace <span aria-hidden="true">→</span></Link>
      </section>
    </main>
  )
}
