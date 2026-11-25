import React from 'react'
import pizza from '../assets/landing-pizza.webp'
import './landingPage.css'

const recursos = [
  {
    numero: '01',
    nome: 'Pedidos',
    titulo: 'Tudo começa com um bom pedido.',
    texto: 'Acompanhe os pedidos e a cozinha em um fluxo organizado, do atendimento ao preparo.',
    detalhe: 'DO BALCÃO À COZINHA',
  },
  {
    numero: '02',
    nome: 'Cardápio digital',
    titulo: 'Seu cardápio, sempre à mesa.',
    texto: 'Apresente seus produtos online e facilite os pedidos no delivery, no balcão ou na mesa.',
    detalhe: 'UMA VITRINE PARA VENDER',
  },
  {
    numero: '03',
    nome: 'Entregas',
    titulo: 'O cuidado continua no caminho.',
    texto: 'Organize entregas, acompanhe o andamento e conecte sua operação aos entregadores.',
    detalhe: 'DA COZINHA AO CLIENTE',
  },
  {
    numero: '04',
    nome: 'Estoque',
    titulo: 'Sua cozinha pronta para servir.',
    texto: 'Acompanhe ingredientes, compras e movimentações para manter a operação em dia.',
    detalhe: 'MAIS CONTROLE NA ROTINA',
  },
  {
    numero: '05',
    nome: 'Gestão',
    titulo: 'Enxergue além do próximo pedido.',
    texto: 'Reúna informações da operação e do negócio para tomar decisões com mais clareza.',
    detalhe: 'O NEGÓCIO EM PERSPECTIVA',
  },
]

function Arrow({ diagonal = false }) {
  return <span aria-hidden="true">{diagonal ? '↗' : '→'}</span>
}

export default function LandingPage() {
  return (
    <div className="landing">
      <header className="landing-header">
        <a className="landing-brand" href="/" aria-label="Delivery Fábrica, início">
          <span className="landing-brand-mark" aria-hidden="true">df<span>.</span></span>
          <span className="landing-brand-name">delivery<br /><strong>fábrica</strong></span>
        </a>
        <nav className="landing-nav" aria-label="Navegação principal">
          <a className="landing-nav-link" href="#recursos">O sistema</a>
          <a className="landing-nav-link" href="#beneficios">Para seu negócio</a>
          <a className="landing-access" href="/login">Acessar minha conta <Arrow diagonal /></a>
        </nav>
      </header>

      <main>
        <section className="landing-hero" aria-labelledby="landing-title">
          <div className="landing-hero-copy">
            <p className="landing-kicker"><span /> TECNOLOGIA COM SABOR DE NEGÓCIO</p>
            <h1 id="landing-title">Seu restaurante<br />tem <em>muito</em><br />para servir<span>.</span></h1>
            <p className="landing-hero-description">
              A gente cuida da operação para você cuidar do que importa: experiências que dão vontade de voltar.
            </p>
            <div className="landing-hero-actions">
              <a className="landing-button landing-button-light" href="#recursos">Conhecer o sistema <Arrow diagonal /></a>
              <span className="landing-hero-note">Feito para quem vive<br />a gastronomia.</span>
            </div>
          </div>
          <div className="landing-hero-art" aria-hidden="true">
            <div className="landing-art-orbit landing-art-orbit-one" />
            <div className="landing-art-orbit landing-art-orbit-two" />
            <span className="landing-art-caption">BOA COMIDA.<br />BOA GESTÃO.</span>
            <div className="landing-pizza">
              {/* Foto: Diego Arenas de Rodrigo, Unsplash (https://unsplash.com/photos/oj0GX4lCYFI). */}
              <img className="landing-pizza-image" src={pizza} alt="" width="900" height="900" fetchPriority="high" />
            </div>
            <span className="landing-art-stamp">feito para<br /><strong>servir bem</strong><span>✳</span></span>
            <span className="landing-art-index">01 / À MESA</span>
          </div>
          <div className="landing-hero-bottom">
            <span>GESTÃO GASTRONÔMICA</span>
            <span>ROLE PARA DESCOBRIR ↓</span>
          </div>
        </section>

        <section className="landing-intro landing-reveal" id="beneficios">
          <div className="landing-section-label"><span>01</span> A IDEIA É SIMPLES</div>
          <div className="landing-intro-content">
            <h2>Mais tempo para<br /><em>o que alimenta</em><br />o seu negócio.</h2>
            <div className="landing-intro-aside">
              <span className="landing-spark" aria-hidden="true">✳</span>
              <p>Da primeira escolha no cardápio ao último detalhe da operação, tenha uma visão mais clara da sua rotina.</p>
              <a href="#recursos">Explore as possibilidades <Arrow /></a>
            </div>
          </div>
        </section>

        <section className="landing-features" id="recursos" aria-labelledby="landing-features-title">
          <div className="landing-features-heading landing-reveal">
            <div className="landing-section-label"><span>02</span> UMA OPERAÇÃO MAIS CONECTADA</div>
            <div className="landing-features-title">
              <h2 id="landing-features-title">Os ingredientes<br />de uma <em>boa gestão.</em></h2>
              <p>Um sistema pensado para acompanhar o ritmo de quem abre as portas todos os dias.</p>
            </div>
          </div>
          <div className="landing-feature-list">
            {recursos.map((recurso) => (
              <article className="landing-feature landing-reveal" key={recurso.numero}>
                <div className="landing-feature-index"><span>{recurso.numero}</span><strong>{recurso.nome}</strong></div>
                <h3>{recurso.titulo}</h3>
                <div className="landing-feature-description">
                  <p>{recurso.texto}</p>
                  <span>{recurso.detalhe}</span>
                </div>
                <span className="landing-feature-arrow" aria-hidden="true">↗</span>
              </article>
            ))}
          </div>
        </section>

        <section className="landing-closing landing-reveal">
          <div className="landing-section-label"><span>03</span> O PRÓXIMO PASSO</div>
          <div className="landing-closing-content">
            <p>PARA QUEM FAZ ACONTECER</p>
            <h2>Seu talento é servir.<br /><em>O nosso é conectar.</em></h2>
            <p className="landing-closing-text">Mais organização para a sua operação. Mais espaço para o seu restaurante crescer.</p>
            <a className="landing-button landing-button-dark" href="/login">Acessar minha conta <Arrow diagonal /></a>
          </div>
          <span className="landing-closing-star" aria-hidden="true">✳</span>
        </section>
      </main>

      <footer className="landing-footer">
        <div className="landing-footer-brand">delivery <strong>fábrica.</strong></div>
        <p>Tecnologia para quem alimenta bons encontros.</p>
        <a href="/login">Área administrativa <Arrow diagonal /></a>
      </footer>
    </div>
  )
}
