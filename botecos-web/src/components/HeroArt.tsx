/** Balcão de boteco desenhado: aparece no topo enquanto não há foto de destaque. */
export function HeroArt({ className = '' }: { className?: string }) {
  return (
    <svg viewBox="0 0 520 420" className={className} role="img" aria-label="Desenho de um balcão com chopp, torresmo e pimenta">
      <circle cx="270" cy="190" r="176" fill="#F6B31B" />
      <g fill="#DE9A05">{Array.from({ length: 24 }, (_, i) => <path key={i} d="M270 190 266 8h8z" transform={`rotate(${i * 15} 270 190)`} opacity=".55" />)}</g>
      <rect x="0" y="330" width="520" height="90" rx="10" fill="#7A4A24" /><rect x="0" y="330" width="520" height="16" rx="8" fill="#9A6234" />
      <path d="M0 372h520M60 346v74M190 346v26M330 372v48M430 346v26" stroke="#5E3717" strokeWidth="3" />
      {/* caneca */}
      <path d="M298 160h34a30 30 0 0 1 30 30v56a30 30 0 0 1-30 30h-34v-24h28a12 12 0 0 0 12-12v-44a12 12 0 0 0-12-12h-28z" fill="#FFF8EA" />
      <path d="M160 130h146v190a16 16 0 0 1-16 16H176a16 16 0 0 1-16-16z" fill="#FFF8EA" /><path d="M172 150h122v164a10 10 0 0 1-10 10H182a10 10 0 0 1-10-10z" fill="#E8930C" />
      <path d="M196 186v112M233 186v112M270 186v112" stroke="#F6B31B" strokeWidth="13" strokeLinecap="round" />
      <path d="M152 148a26 26 0 0 1 12-48 38 38 0 0 1 68-20 34 34 0 0 1 60 16 28 28 0 0 1 22 52c-6 6-12 5-16 5-4 0-6 26-18 26s-10-22-20-22-10 10-20 10-12-14-22-14-14 5-24 5-14 4-22 2-16-6-20-12z" fill="#FFFDF8" />
      {/* prato */}
      <ellipse cx="410" cy="334" rx="92" ry="15" fill="#FFF8EA" /><ellipse cx="410" cy="330" rx="68" ry="9" fill="#E9DAC0" />
      <g fill="#A8481B" stroke="#7E3210" strokeWidth="3"><path d="M352 326c-6-20 14-34 30-24 8-18 34-14 36 2 14-12 38-2 34 16 8 2 8 8 4 10H356z" /><path d="M376 304c0-20 26-30 38-14 14-8 28 6 20 18" /></g>
      {/* pimenta e copo */}
      <path d="M62 250h34v14c14 6 18 18 18 30v36H44v-36c0-12 4-24 18-30z" fill="#C22820" /><rect x="58" y="232" width="42" height="20" rx="4" fill="#1C100B" /><rect x="50" y="290" width="58" height="26" fill="#FFF8EA" /><path d="M66 308c4-14 16-14 26-10-6 10-16 12-26 10z" fill="#C22820" />
    </svg>
  )
}
