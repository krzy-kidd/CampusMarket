import { Link, useOutletContext } from 'react-router-dom'
import BrandLogo from '../components/BrandLogo.jsx'
import { Badge, Button } from '../components/ui.jsx'
import campusPhoto from '../assets/images/images-16.jpg'
import Aurora from '../components/reactbits/Aurora/Aurora.jsx'
import SpotlightCard from '../components/reactbits/SpotlightCard/SpotlightCard.jsx'
import ShinyText from '../components/reactbits/ShinyText/ShinyText.jsx'
import Magnet from '../components/reactbits/Magnet/Magnet.jsx'
import DotPattern from '../components/reactbits/DotPattern/DotPattern.jsx'
import AnimatedGradientText from '../components/reactbits/AnimatedGradientText/AnimatedGradientText.jsx'
import Marquee from '../components/reactbits/Marquee/Marquee.jsx'
import BorderBeam from '../components/reactbits/BorderBeam/BorderBeam.jsx'
import { BentoCard, BentoGrid } from '../components/reactbits/BentoGrid/BentoGrid.jsx'
import ScrollReveal from '../components/reactbits/ScrollReveal/ScrollReveal.jsx'
import BlurText from '../components/reactbits/BlurText/BlurText.jsx'
import RotatingText from '../components/reactbits/RotatingText/RotatingText.jsx'
import ClickSpark from '../components/reactbits/ClickSpark/ClickSpark.jsx'
import Noise from '../components/reactbits/Noise/Noise.jsx'
import '../styles/magic-landing.css'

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
        <DotPattern className="landing-hero-dots" radius={1.1} width={20} height={20} />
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
            <h1>Buy and Sell Within Your <AnimatedGradientText speed={9}>Campus Community.</AnimatedGradientText></h1>
            <p>
              Discover affordable{' '}
              <RotatingText
                words={['textbooks', 'chargers', 'notebooks', 'dorm essentials', 'uniforms']}
              />{' '}
              and sell items you no longer need—all with verified WMSU students.
            </p>
            <div className="landing-actions">
              <ClickSpark sparkColor="#a71930" sparkRadius={20}>
                <Button to="/marketplace">Browse marketplace <span aria-hidden="true">→</span></Button>
              </ClickSpark>
              {!adminPreview && (
                <ClickSpark sparkColor="#d9822b" sparkRadius={20}>
                  <Button to="/register" variant="secondary">Create account</Button>
                </ClickSpark>
              )}
            </div>
          </div>
          <div className="landing-campus-visual" aria-hidden="true">
            <img className="landing-campus-image" src={campusPhoto} alt="" width="678" height="452" />
            <BorderBeam size={190} duration={16} delay={4} colorFrom="#ff7796" colorTo="#ffda58" />
            <span className="landing-chip landing-chip--verified">
              <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M4 10.5 8.2 14.5 16 6" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
              </svg>
              Verified students
            </span>
            <span className="landing-chip landing-chip--price">₱ Fixed prices</span>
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
      <section className="landing-marquee-band" aria-label="Marketplace at a glance">
        <Marquee speed={38} className="landing-marquee">
          {[
            'COR-verified sellers',
            'Fixed prices',
            'Campus meetups',
            'WMSU students only',
            'Buy · Sell · Connect',
          ].map((item) => (
            <span className="landing-marquee-item" key={item}>
              {item}
              <span className="landing-marquee-star" aria-hidden="true">✦</span>
            </span>
          ))}
        </Marquee>
      </section>
      <ScrollReveal as="section" className="landing-proof-row" aria-label="Marketplace highlights">
        <div><span aria-hidden="true">✓</span><strong>Verified students</strong><small>A safer campus marketplace</small></div>
        <div><span aria-hidden="true">₱</span><strong>Fixed prices</strong><small>Clear and straightforward</small></div>
        <div><span aria-hidden="true">⌖</span><strong>Meet on campus</strong><small>Built around the WMSU community</small></div>
      </ScrollReveal>
      <ScrollReveal as="section" className="landing-section landing-about" aria-labelledby="about-heading">
        <div className="landing-section-heading landing-about-heading" id="how-it-works">
          <p className="landing-eyebrow">About RECREO</p>
          <h2 id="about-heading"><BlurText text="A campus marketplace made for WMSU students." /></h2>
          <p className="landing-about-lede">
            RECREO connects verified WMSU students to buy and sell essentials at fixed prices,
            coordinate a public campus meetup, and confirm each handoff inside the transaction.
            Admins review reports and disputes, so both sides keep a record.
          </p>
        </div>
        <BentoGrid className="landing-steps-bento">
          <BentoCard as="article" className="landing-step landing-step--feature" span={5}>
            <BorderBeam size={150} duration={14} colorFrom="#ff7796" colorTo="#ffda58" />
            <span>01</span>
            <h3>Verify your account</h3>
            <p>Sign up with your WMSU email and submit your COR for the current academic year.</p>
          </BentoCard>
          <BentoCard as="article" className="landing-step" span={3}>
            <span>02</span>
            <h3>Browse or list</h3>
            <p>Explore campus items, or publish a fixed-price listing after verification.</p>
          </BentoCard>
          <BentoCard as="article" className="landing-step" span={4}>
            <span>03</span>
            <h3>Find what you need</h3>
            <p>Discover books, school supplies, electronics, and more from the WMSU community.</p>
          </BentoCard>
        </BentoGrid>
        <div className="landing-subsection" id="transaction-process">
          <div className="landing-section-heading">
            <p className="landing-eyebrow">Transactions</p>
            <h2><BlurText text="How a deal works." /></h2>
          </div>
          <ol className="landing-process-steps">
            <li className="landing-step">
              <span>01</span>
              <h3>Find and purchase</h3>
              <p>Find the item you need, open its listing, and start the purchase. The price is fixed by the listing, and the item stays reserved while you arrange the meetup.</p>
            </li>
            <li className="landing-step">
              <span>02</span>
              <h3>Agree on meetup and payment</h3>
              <p>Both sides confirm the same meetup date, time, and campus location. Record the payment method inside the transaction before paying.</p>
            </li>
            <li className="landing-step">
              <span>03</span>
              <h3>Meet and confirm</h3>
              <p>Check the item at the meetup point. Both participants confirm payment and completion before the listing is marked sold.</p>
            </li>
            <li className="landing-step">
              <span>04</span>
              <h3>Resolve or review</h3>
              <p>Either side can request cancellation. Problems can be reported for admin review, and each side can leave one review after completion.</p>
            </li>
          </ol>
          <div className="landing-rules">
            <h2>Marketplace rules</h2>
            <ul>
              <li>Only verified WMSU students can list items and transact.</li>
              <li>Keep the agreed payment method and meetup point. Do not pay outside the transaction or meet somewhere else.</li>
              <li>Prices are fixed: one item per purchase request, at the listed price.</li>
              <li>Both sides must confirm. Either side can cancel before completion, and an arranged meetup follows the seller-unlock response window.</li>
              <li>Prohibited items, scams, and abusive behavior can be removed. Accounts can be restricted or suspended, and repeated violations lower your trust indicator.</li>
              <li>RECREO coordinates the exchange but does not process or guarantee payment. Disputes are reviewed by a Super Admin.</li>
            </ul>
          </div>
        </div>
      </ScrollReveal>
      <ScrollReveal as="section" className="landing-categories">
        <div className="landing-section-heading" id="categories">
          <p className="landing-eyebrow">Explore</p>
          <h2><BlurText text="Shop by category" /></h2>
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
      </ScrollReveal>
      <ScrollReveal as="section" className="landing-safety" aria-labelledby="landing-safety-heading">
        <Noise className="landing-safety-noise" />
        <div className="landing-safety-inner">
          <div className="landing-safety-intro">
            <span className="landing-safety-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none">
                <path d="M12 3 5 6v5c0 4.4 2.9 8.3 7 9.6 4.1-1.3 7-5.2 7-9.6V6l-7-3Z" stroke="currentColor" strokeWidth="1.7" strokeLinejoin="round" />
                <path d="m9 12 2 2 4-4" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" />
              </svg>
            </span>
            <p className="landing-eyebrow">Safety notice</p>
            <h2 id="landing-safety-heading"><BlurText text="Deal safely on campus" /></h2>
            <p>
              RECREO connects WMSU students, but it is not a party to your transaction and does not
              process or guarantee payment.
            </p>
          </div>
          <ul className="landing-safety-points">
            <li>
              <strong>Stay inside the transaction</strong>
              <span>Use the payment method and meetup point agreed inside the transaction.</span>
            </li>
            <li>
              <strong>Meet at the agreed campus location</strong>
              <span>Public, campus meetup points only. Do not move the deal somewhere else.</span>
            </li>
            <li>
              <strong>Report anything suspicious</strong>
              <span>Admins review reports and can restrict or suspend accounts.</span>
            </li>
          </ul>
          <p className="landing-safety-note">
            RECREO is not obligated for another user&apos;s wrongdoing, including paying outside the
            agreed payment method or meeting somewhere other than the agreed meetup point.
          </p>
        </div>
      </ScrollReveal>
    </main>
  )
}
