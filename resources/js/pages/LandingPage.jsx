import Navbar from '../components/Navbar';
import React, { useState } from 'react';
import useDivisions from '../hooks/useDivisions';
import useInternshipPeriodStatus from '../hooks/useInternshipPeriodStatus';

function ProfilePhoto({ src, alt, initials, className }) {
  const [failed, setFailed] = useState(false);

  if (failed) {
    return (
      <div aria-label={alt} role="img" className={`${className} flex items-center justify-center bg-[#e0f2fe] text-xl font-bold text-[#0284c7]`}>
        {initials}
      </div>
    );
  }

  return <img src={src} alt={alt} onError={() => setFailed(true)} className={className} />;
}

function SocialIcon({ name }) {
  if (name === 'Facebook') {
    return <svg viewBox="0 0 24 24" aria-hidden="true" className="h-[18px] w-[18px] fill-current"><path d="M13.5 21v-7h2.4l.4-2.8h-2.8V9.4c0-.8.3-1.4 1.4-1.4h1.5V5.6c-.3 0-1.2-.1-2.3-.1-2.3 0-3.8 1.4-3.8 3.9v1.8H8v2.8h2.3v7h3.2Z" /></svg>;
  }

  if (name === 'Instagram') {
    return <svg viewBox="0 0 24 24" aria-hidden="true" className="h-[18px] w-[18px] fill-none stroke-current" strokeWidth="2"><rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.5" cy="6.7" r="1" className="fill-current stroke-none" /></svg>;
  }

  if (name === 'YouTube') {
    return <svg viewBox="0 0 24 24" aria-hidden="true" className="h-[19px] w-[19px]"><path fill="currentColor" d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.4.5A3 3 0 0 0 .5 6.2 31 31 0 0 0 0 12a31 31 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.5 9.4.5 9.4.5s7.5 0 9.4-.5a3 3 0 0 0 2.1-2.1A31 31 0 0 0 24 12a31 31 0 0 0-.5-5.8Z" /><path fill="white" d="m9.6 15.8 6.3-3.8-6.3-3.8v7.6Z" /></svg>;
  }

  return <svg viewBox="0 0 24 24" aria-hidden="true" className="h-4 w-4 fill-current"><path d="M18.9 2H22l-6.8 7.8L23.2 22h-6.3l-4.9-7.4L5.5 22H2.4l7.3-8.4L1.9 2h6.5l4.4 6.9L18.9 2Zm-1.1 18h1.7L7.4 3.9H5.6L17.8 20Z" /></svg>;
}

// Foto untuk masing-masing bidang (4 Bidang Utama)
const divisionPortraits = {
  ikp: '/images/pimpinan/kabid-ikp.png',
  aptika: '/images/pimpinan/kabid-aptika.png',
  statistik: '/images/pimpinan/kabid-statistik.png',
  tki: '/images/pimpinan/kabid-tki.png',
};

// Identitas pada landing page mengikuti penempatan resmi Kabid per bidang.
// Nilai ini juga mencegah data akun Kabid lama/duplikat memasangkan nama ke foto bidang lain.
const landingKabidProfiles = {
  ikp: { name: 'Eka Rismawina, SP., MP', position: 'Kabid IKP' },
  aptika: { name: 'M. Zainaini, S.Kom, M.T', position: 'Kabid Aptika' },
};

const divisionOrder = ['ikp', 'statistik', 'aptika', 'tki'];

export default function LandingPage({ onNavigateLogin, onNavigateRegister, onNavigateTracking }) {
  const [activeTab, setActiveTab] = useState('home');
  const { divisions, error: divisionError } = useDivisions();
  const { period, loading: periodLoading, error: periodError } = useInternshipPeriodStatus();
  const periodDivisions = period?.divisions || [];
  const hasOpenPeriod = periodDivisions.some((division) => division.can_register);
  const allPeriodsFull = periodDivisions.length > 0
    && periodDivisions.every((division) => ['full', 'division_full'].includes(division.availability_status));
  const periodLabel = period?.period_label || 'periode berjalan';

  // Filter agar Sekretariat tidak muncul di daftar bidang/kabid
  const filteredDivisions = divisions
    .filter((division) => (division.code || division.slug || division.name || '').toLowerCase() !== 'sekretariat')
    .sort((left, right) => {
      const leftCode = String(left.code || left.slug || '').toLowerCase();
      const rightCode = String(right.code || right.slug || '').toLowerCase();
      const leftIndex = divisionOrder.indexOf(leftCode);
      const rightIndex = divisionOrder.indexOf(rightCode);
      return (leftIndex < 0 ? divisionOrder.length : leftIndex) - (rightIndex < 0 ? divisionOrder.length : rightIndex);
    });

  const scrollToSection = (id) => {
    setActiveTab(id);
    const element = document.getElementById(id);
    if (element) {
      element.scrollIntoView({ behavior: 'smooth' });
    }
  };

  const scrollToTop = () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  return (
    <div className="min-h-screen bg-[#f0f9ff] font-sans text-[#1e293b] selection:bg-[#e0f2fe] selection:text-[#0284c7]">
      
      {/* --- NAVBAR --- */}
      <Navbar
        currentTab={activeTab}
        setCurrentTab={scrollToSection}
        onNavigateLogin={onNavigateLogin}
      />

      {/* --- SECTION 1: HERO --- */}
      <section 
        id="home" 
        className="relative w-full min-h-[calc(100vh-80px)] flex items-center overflow-hidden bg-[#f0f9ff]"
      >
        <div className="absolute inset-y-0 right-0 w-full lg:w-3/5 pointer-events-none z-0">
          <img
            src="/images/logo/diskominfo.png"
            alt="Gedung Diskominfo Tabalong"
            className="w-full h-full object-cover object-center"
          />
          <div className="absolute inset-0 bg-gradient-to-r from-[#f0f9ff] via-[#f0f9ff]/50 via-25% to-transparent" />
          <div className="absolute inset-0 bg-gradient-to-t from-[#f0f9ff] via-transparent to-transparent opacity-90" />
        </div>

        <div className="max-w-7xl mx-auto px-6 md:px-12 py-12 relative z-10 w-full">
          <div className="max-w-2xl space-y-6 bg-[#f0f9ff]/60 backdrop-blur-[2px] p-4 rounded-2xl lg:bg-transparent lg:p-0">
            
            <h1 className="text-4xl md:text-5xl lg:text-6xl font-extrabold text-[#0f172a] leading-[1.15] tracking-tight">
              Sistem Informasi Magang untuk Masa Depan{' '}
              <span className="text-[#0284c7] bg-clip-text text-transparent bg-gradient-to-r from-[#38bdf8] to-[#0284c7]">
                yang Lebih Baik
              </span>
            </h1>
            
            <p className="text-base md:text-lg text-[#334155] font-medium leading-relaxed">
              SIMAGANG hadir sebagai platform resmi untuk memudahkan mahasiswa dalam mengelola seluruh proses magang, mulai dari pengajuan, pelaksanaan, hingga penilaian secara online dan terintegrasi.
            </p>

            {!hasOpenPeriod && (
              <aside
                className="mb-4 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sky-900"
                role={periodError ? 'alert' : 'status'}
              >
                <h2 className="font-bold">
                  {periodLoading
                    ? 'Memeriksa Status Periode Pendaftaran'
                    : periodError
                      ? 'Status Pendaftaran Belum Tersedia'
                      : allPeriodsFull
                        ? `Pendaftaran Periode ${periodLabel} Telah Ditutup`
                        : `Pendaftaran Periode ${periodLabel} Belum Dibuka`}
                </h2>
                <p className="mt-1 text-sm leading-relaxed">
                  {periodLoading
                    ? 'Sedang memeriksa jadwal dan kuota pendaftaran terbaru.'
                    : periodError
                      ? periodError
                      : allPeriodsFull
                        ? 'Mohon maaf, pendaftaran magang untuk periode ini telah ditutup karena kuota sudah penuh.'
                        : 'Pendaftaran magang untuk periode berjalan saat ini belum dibuka. Silakan cek halaman ini secara berkala.'}
                </p>
              </aside>
            )}

            {/* --- BUTTONS --- */}
            <div className="flex flex-col gap-3 pt-2 sm:flex-row">
              <button
                type="button"
                onClick={hasOpenPeriod ? onNavigateRegister : undefined}
                disabled={!hasOpenPeriod}
                aria-disabled={!hasOpenPeriod}
                className={hasOpenPeriod
                  ? 'group inline-flex cursor-pointer items-center justify-between gap-4 rounded-full bg-gradient-to-r from-[#0284c7] to-[#38bdf8] px-7 py-3.5 text-base font-bold text-white shadow-lg shadow-[#0284c7]/20 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-[#0284c7]/30'
                  : 'inline-flex cursor-not-allowed items-center justify-between gap-4 rounded-full border border-slate-300 bg-slate-200 px-7 py-3.5 text-base font-bold text-slate-400'}
              >
                <span>{hasOpenPeriod ? 'Daftar Sekarang' : periodLoading ? 'Memeriksa Periode...' : periodError ? 'Pendaftaran Tidak Tersedia' : 'Pendaftaran Belum Dibuka'}</span>
                {hasOpenPeriod ? (
                  <span className="flex h-8 w-8 items-center justify-center rounded-full bg-white/20" aria-hidden="true">
                    <svg className="h-4 w-4 text-white" fill="none" stroke="currentColor" strokeWidth="2.5" viewBox="0 0 24 24">
                      <path strokeLinecap="round" strokeLinejoin="round" d="M5 12h14m-7-7 7 7-7 7" />
                    </svg>
                  </span>
                ) : (
                  <span className="flex h-8 w-8 items-center justify-center rounded-full bg-slate-300/60" aria-hidden="true">
                    <svg className="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24">
                      <rect x="5" y="10" width="14" height="11" rx="2"></rect>
                      <path strokeLinecap="round" strokeLinejoin="round" d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                    </svg>
                  </span>
                )}
              </button>

              <button
                type="button"
                onClick={onNavigateTracking}
                className="group inline-flex items-center justify-between gap-4 rounded-full bg-gradient-to-r from-[#0284c7] to-[#38bdf8] px-7 py-3.5 text-base font-bold text-white shadow-lg shadow-[#0284c7]/20 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-[#0284c7]/30 cursor-pointer"
              >
                <span>Cek Status Pengajuan</span>
                <span className="w-8 h-8 rounded-full bg-white/20 flex items-center justify-center group-hover:translate-x-1 transition-transform">
                  <svg className="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                  </svg>
                </span>
              </button>
            </div>

          </div>
        </div>
      </section>

      {/* --- SECTION 2: PANDUAN --- */}
      <section id="panduan" className="py-20 bg-[#f0f9ff] relative z-10">
        <div className="max-w-7xl mx-auto px-6 md:px-12 space-y-12">
          
          <div className="max-w-2xl">
            <span className="text-xs font-black tracking-widest text-[#0284c7] uppercase mb-2 block">
              PANDUAN
            </span>
            <h2 className="text-3xl md:text-4xl font-extrabold text-[#0f172a] tracking-tight leading-tight mb-4">
              Kelola proses magang secara mandiri dan transparan.
            </h2>
            <p className="text-base text-[#64748b] font-normal leading-relaxed">
              Seluruh alur pelayanan magang kini dilakukan serba digital, mulai dari pengajuan berkas hingga penerbitan sertifikat.
            </p>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-4 gap-6 pt-4">
            {[
              {
                step: "01",
                title: "Registrasi Online",
                desc: "Isi data diri, buat password akun, dan pilih bidang tujuan secara langsung di portal."
              },
              {
                step: "02",
                title: "Unggah Berkas",
                desc: "Lampirkan surat pengantar institusi, CV, transkrip nilai, dan kartu siswa/mahasiswa."
              },
              {
                step: "03",
                title: "Verifikasi Sistem",
                desc: "Tim Diskominfo Tabalong akan memeriksa kelengkapan berkas yang Anda unggah secara online."
              },
              {
                step: "04",
                title: "Pelaksanaan & Jurnal",
                desc: "Login ke akun Anda untuk mengisi jurnal kegiatan harian dan mengunduh sertifikat magang."
              }
            ].map((item, idx) => (
              <div key={idx} className="p-6 rounded-2xl bg-white/80 border border-[#bae6fd]/60 hover:border-[#38bdf8] hover:bg-white transition-all group shadow-sm hover:shadow-md">
                <span className="text-2xl font-black text-[#0284c7] mb-3 block group-hover:scale-110 transition-transform">
                  {item.step}
                </span>
                <h3 className="text-lg font-bold text-[#0f172a] mb-2">{item.title}</h3>
                <p className="text-sm text-[#64748b] leading-relaxed">{item.desc}</p>
              </div>
            ))}
          </div>

        </div>
      </section>

      {/* --- SECTION 3: TENTANG KAMI (STRUKTUR ORGANISASI) --- */}
      <section id="tentang" className="py-20 bg-[#e0f2fe]/40 border-y border-[#bae6fd]/60 relative z-10">
        <div className="max-w-7xl mx-auto px-6 md:px-12 space-y-12">
          
          <div className="max-w-3xl">
            <span className="text-xs font-black tracking-widest text-[#0284c7] uppercase mb-2 block">
              TENTANG KAMI
            </span>
            <h2 className="text-3xl md:text-4xl font-extrabold text-[#0f172a] tracking-tight leading-tight mb-4">
              Struktur Organisasi Diskominfo Kabupaten Tabalong
            </h2>
            <p className="text-base text-[#64748b] font-normal leading-relaxed">
              Mengenal jajaran pimpinan dan bidang kerja yang menaungi pelaksanaan program magang di Dinas Komunikasi dan Informatika Kabupaten Tabalong.
            </p>
          </div>

          <div className="space-y-10">
            
            {/* 1. KADIS & SEKRETARIS */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-8 max-w-5xl mx-auto">
              
              {/* Card Kepala Dinas */}
              <div className="group p-8 md:p-10 rounded-3xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-xl hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center relative overflow-hidden">
                <div className="relative p-2 rounded-full mb-5 bg-[#e0f2fe] group-hover:bg-white transition-colors shadow-inner">
                  <ProfilePhoto 
                    src="/images/pimpinan/kadis.png" 
                    alt="Foto Kepala Dinas" 
                    initials="ES" 
                    className="w-32 h-32 md:w-36 md:h-36 rounded-full object-cover border-4 border-white shadow-md" 
                  />
                </div>
                <span className="text-xs md:text-sm font-extrabold uppercase tracking-wider block mb-2 text-[#0284c7] group-hover:text-[#0369a1] transition-colors">
                  Kepala Dinas Komunikasi dan Informatika
                </span>
                <h3 className="text-2xl md:text-3xl font-black text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                  Eddy Suriyani, S.Sos., M.A.
                </h3>
              </div>

              {/* Card Sekretaris Dinas */}
              <div className="group p-8 md:p-10 rounded-3xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-xl hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center relative overflow-hidden">
                <div className="relative p-2 rounded-full mb-5 bg-[#e0f2fe] group-hover:bg-white transition-colors shadow-inner">
                  <ProfilePhoto
                    src="/images/pimpinan/sekdin.png"
                    alt="Foto Sekretaris Dinas"
                    initials="RF"
                    className="w-32 h-32 md:w-36 md:h-36 rounded-full object-cover border-4 border-white shadow-md"
                  />
                </div>
                <span className="text-xs md:text-sm font-extrabold uppercase tracking-wider block mb-2 text-[#0284c7] group-hover:text-[#0369a1] transition-colors">
                  Sekretaris Dinas
                </span>
                <h3 className="text-2xl md:text-3xl font-black text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                  Rully Febriansyah, S.I.Kom., M.I.Kom.
                </h3>
              </div>

            </div>

            {/* Garis Penghubung Alur Struktur */}
            <div className="flex justify-center items-center">
              <div className="w-0.5 h-10 bg-[#38bdf8]/60"></div>
            </div>

            {/* 2. KABID (4 BIDANG UTAMA) */}
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6 max-w-7xl mx-auto">
              {filteredDivisions.length > 0 ? filteredDivisions.map((division) => {
                const divisionCode = String(division.code || division.slug || '').toLowerCase();
                const kabidProfile = landingKabidProfiles[divisionCode];
                const kabidName = kabidProfile?.name || division.active_kabid?.name || division.name;
                const kabidPosition = kabidProfile?.position || division.active_kabid?.position || 'Kepala Bidang';

                return (
                <div key={division.id} className="group p-6 rounded-2xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-md hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center">
                  <div className="relative p-1.5 rounded-full mb-3 bg-[#e0f2fe] group-hover:bg-white transition-colors">
                    <ProfilePhoto
                      src={divisionPortraits[divisionCode]}
                      alt={`Foto ${kabidName}`}
                      initials={kabidName.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase()}
                      className="h-24 w-24 rounded-full border-2 border-white object-cover shadow-sm"
                    />
                  </div>
                  <span className="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold mb-2.5 bg-[#e0f2fe] text-[#0284c7] group-hover:bg-white group-hover:text-[#0369a1] transition-colors">
                    {division.name}
                  </span>
                  <h4 className="text-base font-extrabold mb-1 text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                    {kabidName}
                  </h4>
                  <p className="text-xs font-bold mb-3 text-[#64748b] group-hover:text-[#0284c7] transition-colors">
                    {kabidPosition}
                  </p>
                  <p className="text-xs leading-relaxed border-t border-[#f1f5f9] pt-3 w-full text-left text-[#64748b] group-hover:border-[#bae6fd] group-hover:text-[#334155] transition-colors">
                    {division.description || 'Informasi bidang belum tersedia.'}
                  </p>
                </div>
              );
              }) : (
                <>
                  {/* Fallback Kabid IKP */}
                  <div className="group p-6 rounded-2xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-md hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center">
                    <div className="relative p-1.5 rounded-full mb-3 bg-[#e0f2fe] group-hover:bg-white transition-colors">
                      <ProfilePhoto 
                        src="/images/pimpinan/kabid-ikp.png" 
                        alt="Foto Kabid IKP" 
                        initials="ER" 
                        className="w-24 h-24 rounded-full object-cover border-2 border-white shadow-sm" 
                      />
                    </div>
                    <span className="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold mb-2.5 bg-[#e0f2fe] text-[#0284c7] group-hover:bg-white group-hover:text-[#0369a1] transition-colors">
                      Bidang IKP
                    </span>
                    <h4 className="text-base font-extrabold mb-1 text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                      Eka Rismawina, S.P., M.P.
                    </h4>
                    <p className="text-xs font-bold mb-3 text-[#64748b] group-hover:text-[#0284c7] transition-colors">
                      Kabid Informasi & Komunikasi Publik
                    </p>
                    <p className="text-xs leading-relaxed border-t border-[#f1f5f9] pt-3 w-full text-left text-[#64748b] group-hover:border-[#bae6fd] group-hover:text-[#334155] transition-colors">
                      Mengurusi kemitraan media, pengelolaan pengaduan masyarakat seperti SP4N-LAPOR, PPID, serta diseminasi informasi publik.
                    </p>
                  </div>

                  {/* Fallback Kabid APTIKA */}
                  <div className="group p-6 rounded-2xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-md hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center">
                    <div className="relative p-1.5 rounded-full mb-3 bg-[#e0f2fe] group-hover:bg-white transition-colors">
                      <ProfilePhoto 
                        src="/images/pimpinan/kabid-aptika.png" 
                        alt="Foto Kabid APTIKA" 
                        initials="MZ" 
                        className="w-24 h-24 rounded-full object-cover border-2 border-white shadow-sm" 
                      />
                    </div>
                    <span className="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold mb-2.5 bg-[#e0f2fe] text-[#0284c7] group-hover:bg-white group-hover:text-[#0369a1] transition-colors">
                      Bidang APTIKA
                    </span>
                    <h4 className="text-base font-extrabold mb-1 text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                      Muhammad Zainaini, S.Kom., M.T.
                    </h4>
                    <p className="text-xs font-bold mb-3 text-[#64748b] group-hover:text-[#0284c7] transition-colors">
                      Kabid E-Government & Aplikasi
                    </p>
                    <p className="text-xs leading-relaxed border-t border-[#f1f5f9] pt-3 w-full text-left text-[#64748b] group-hover:border-[#bae6fd] group-hover:text-[#334155] transition-colors">
                      Mengurusi tata kelola SPBE, pengembangan aplikasi daerah, infrastruktur TIK, dan program prioritas 1 Desa 1 Wi-Fi.
                    </p>
                  </div>

                  {/* Fallback Kabid Statistik */}
                  <div className="group p-6 rounded-2xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-md hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center">
                    <div className="relative p-1.5 rounded-full mb-3 bg-[#e0f2fe] group-hover:bg-white transition-colors">
                      <ProfilePhoto 
                        src="/images/pimpinan/kabid-statistik.png" 
                        alt="Foto Kabid Statistik" 
                        initials="MT" 
                        className="w-24 h-24 rounded-full object-cover border-2 border-white shadow-sm" 
                      />
                    </div>
                    <span className="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold mb-2.5 bg-[#e0f2fe] text-[#0284c7] group-hover:bg-white group-hover:text-[#0369a1] transition-colors">
                      Bidang Statistik
                    </span>
                    <h4 className="text-base font-extrabold mb-1 text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                      Muhammad Tabrani, S.Si, M.M.
                    </h4>
                    <p className="text-xs font-bold mb-3 text-[#64748b] group-hover:text-[#0284c7] transition-colors">
                      Kabid Pengelolaan Data & Statistik Daerah
                    </p>
                    <p className="text-xs leading-relaxed border-t border-[#f1f5f9] pt-3 w-full text-left text-[#64748b] group-hover:border-[#bae6fd] group-hover:text-[#334155] transition-colors">
                      Mengelola data dan statistik sektoral daerah, integrasi Satu Data Indonesia/Daerah, serta pengelolaan portal data daerah.
                    </p>
                  </div>

                  {/* Fallback Kabid TKI */}
                  <div className="group p-6 rounded-2xl bg-white border border-[#bae6fd]/80 text-[#0f172a] shadow-sm hover:shadow-md hover:bg-gradient-to-b hover:from-[#e0f2fe] hover:to-[#bae6fd]/70 hover:border-[#7dd3fc] hover:scale-[1.01] transition-all duration-300 flex flex-col items-center text-center">
                    <div className="relative p-1.5 rounded-full mb-3 bg-[#e0f2fe] group-hover:bg-white transition-colors">
                      <ProfilePhoto 
                        src="/images/pimpinan/kabid-tki.png" 
                        alt="Foto Kabid TKI" 
                        initials="MF" 
                        className="w-24 h-24 rounded-full object-cover border-2 border-white shadow-sm" 
                      />
                    </div>
                    <span className="inline-block px-3 py-1 rounded-full text-[11px] font-extrabold mb-2.5 bg-[#e0f2fe] text-[#0284c7] group-hover:bg-white group-hover:text-[#0369a1] transition-colors">
                      Bidang TKI
                    </span>
                    <h4 className="text-base font-extrabold mb-1 text-[#0f172a] group-hover:text-[#0c4a6e] transition-colors">
                      Mahdiani Fauzi, S.T.
                    </h4>
                    <p className="text-xs font-bold mb-3 text-[#64748b] group-hover:text-[#0284c7] transition-colors">
                      Kabid Telekomunikasi & Keamanan Informasi
                    </p>
                    <p className="text-xs leading-relaxed border-t border-[#f1f5f9] pt-3 w-full text-left text-[#64748b] group-hover:border-[#bae6fd] group-hover:text-[#334155] transition-colors">
                      Mengurusi infrastruktur jaringan telekomunikasi, persandian, dan keamanan informasi daerah.
                    </p>
                  </div>
                </>
              )}
            </div>

          </div>

        </div>
      </section>

      {/* --- SECTION 4: BIDANG --- */}
      <section id="bidang" className="py-20 bg-[#f0f9ff] relative z-10">
        <div className="max-w-7xl mx-auto px-6 md:px-12 space-y-12">
          
          <div className="text-center max-w-2xl mx-auto space-y-3">
            <span className="text-xs font-black tracking-widest text-[#0284c7] uppercase block">
              BIDANG PILIHAN MAGANG
            </span>
            <h2 className="text-3xl md:text-4xl font-extrabold text-[#0f172a] tracking-tight">
              Mengenal Bidang di Diskominfo Tabalong
            </h2>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6">
            {filteredDivisions.length === 0 ? (
              <p role={divisionError ? 'alert' : 'status'} className="text-sm text-slate-600 md:col-span-2 xl:col-span-4">
                {divisionError || 'Memuat daftar bidang dan kuota...'}
              </p>
            ) : filteredDivisions.map((division) => {
              const periodDivision = periodDivisions.find((item) => Number(item.id) === Number(division.id));
              const isFull = periodDivision?.availability_status === 'full'
                || periodDivision?.availability_status === 'division_full';

              return (
                <div
                  key={division.id}
                  className="p-8 rounded-3xl bg-white border border-[#bae6fd]/60 hover:bg-[#e0f2fe]/40 hover:border-[#38bdf8] transition-all flex flex-col shadow-sm hover:shadow-md"
                >
                  <h3 className="text-xl font-extrabold text-[#0f172a] mb-3">{division.name}</h3>
                  <p className="text-sm text-[#64748b] leading-relaxed flex-1">
                    {division.description || 'Informasi bidang belum tersedia.'}
                  </p>

                  <div className="mt-6 pt-4 border-t border-[#f1f5f9]">
                    {divisionError ? (
                      <span role="status" className="text-xs font-semibold text-rose-600">
                        Kuota tidak dapat diperbarui: {divisionError}
                      </span>
                    ) : periodLoading ? (
                      <span role="status" className="text-xs font-semibold text-slate-500">
                        Memeriksa kuota periode...
                      </span>
                    ) : periodError ? (
                      <span role="status" className="text-xs font-semibold text-rose-600">
                        Status kuota tidak dapat diperbarui: {periodError}
                      </span>
                    ) : isFull ? (
                      <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-[#fef2f2] text-[#ef4444] border border-[#fee2e2]">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#ef4444] inline-block"></span>
                        Kuota penuh
                      </span>
                    ) : !periodDivision?.can_register ? (
                      <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200">
                        <span className="w-1.5 h-1.5 rounded-full bg-slate-500 inline-block"></span>
                        {periodDivision?.availability_status === 'before_start' && periodDivision.start_date
                          ? `Dibuka ${new Date(`${periodDivision.start_date}T00:00:00`).toLocaleDateString('id-ID')}`
                          : 'Pendaftaran belum dibuka'}
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-[#e0f2fe] text-[#0284c7] border border-[#bae6fd]">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#0284c7] inline-block"></span>
                        {periodDivision.remaining_quota} dari {periodDivision.max_quota ?? periodDivision.monthly_quota} kuota pendaftar; kapasitas aktif {periodDivision.division_remaining_quota} dari {periodDivision.division_quota}
                      </span>
                    )}
                  </div>
                </div>
              );
            })}
          </div>

        </div>
      </section>

      {/* --- SECTION 5: PENDAFTARAN ONLINE --- */}
      <section id="kontak" className="py-20 bg-[#e0f2fe]/50 border-t border-[#bae6fd]/60 relative z-10">
        <div className="max-w-4xl mx-auto px-6 text-center space-y-6">
          <span className="text-xs font-black tracking-widest text-[#0284c7] uppercase block">
            PENDAFTARAN ONLINE
          </span>
          <h2 className="text-4xl md:text-5xl font-extrabold text-[#0f172a] tracking-tight">
            Siap Memulai Magang?
          </h2>
          <p className="text-base md:text-lg text-[#64748b] font-normal leading-relaxed max-w-2xl mx-auto">
            Seluruh proses permohonan magang dilakukan secara online melalui portal SIMAGANG tanpa perlu pengajuan manual.
          </p>
        </div>
      </section>

      {/* --- FOOTER --- */}
      <footer className="bg-[#e0f2fe]/80 text-[#64748b] pt-16 pb-8 border-t border-[#bae6fd]/80 relative z-10">
        <div className="max-w-7xl mx-auto px-6 md:px-12 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-10 pb-12 border-b border-[#bae6fd]/60">
          
          <div className="space-y-4">
            <div className="flex items-center gap-3">
              <img 
                src="/images/logo/logo komdigi.png" 
                alt="Logo Komdigi" 
                className="h-10 w-auto object-contain"
              />
              <div>
                <h3 className="text-sm font-extrabold text-[#0f172a] leading-tight tracking-wide">
                  DINAS KOMUNIKASI DAN INFORMATIKA
                </h3>
                <p className="text-[11px] text-[#0284c7] font-bold tracking-wider uppercase">
                  PEMERINTAH KABUPATEN TABALONG
                </p>
              </div>
            </div>
            
            <p className="text-xs text-[#64748b] leading-relaxed pt-1">
              Portal SIMAGANG resmi untuk pengajuan mandiri, pemantauan jurnal harian, hingga penerbitan sertifikat magang digital.
            </p>

            <div className="flex items-center gap-2 pt-1">
              {[
                { label: 'Facebook', href: 'https://www.facebook.com/mctabalong', color: '#1877F2' },
                { label: 'X / Twitter', href: 'https://x.com/mc_tabalong', icon: '𝕏' },
                { label: 'Instagram', href: 'https://www.instagram.com/mc_tabalong', color: '#A12AC5' },
                { label: 'YouTube', href: 'https://www.youtube.com/@diskominfo_tabalong/videos', color: '#FF0000' },
              ].map((social) => (
                <a
                  key={social.label}
                  href={social.href}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label={social.label}
                  title={social.label}
                  className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-[#bae6fd]/60 bg-white transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:ring-offset-2"
                  style={{ color: social.color || '#111827' }}
                >
                  <SocialIcon name={social.label} />
                </a>
              ))}
            </div>
          </div>

          <div className="space-y-3">
            <h4 className="text-xs font-black text-[#0f172a] uppercase tracking-widest border-b border-[#bae6fd]/60 pb-2">
              TAUTAN NAVIGASI
            </h4>
            <ul className="space-y-2 text-xs font-semibold text-[#64748b]">
              <li>
                <button onClick={() => scrollToSection('home')} className="hover:text-[#0284c7] transition-colors flex items-center gap-1.5">
                  <span className="text-[#0284c7] font-bold">›</span> Beranda
                </button>
              </li>
              <li>
                <button onClick={() => scrollToSection('panduan')} className="hover:text-[#0284c7] transition-colors flex items-center gap-1.5">
                  <span className="text-[#0284c7] font-bold">›</span> Panduan Magang
                </button>
              </li>
              <li>
                <button onClick={() => scrollToSection('tentang')} className="hover:text-[#0284c7] transition-colors flex items-center gap-1.5">
                  <span className="text-[#0284c7] font-bold">›</span> Struktur Organisasi
                </button>
              </li>
              <li>
                <button onClick={() => scrollToSection('bidang')} className="hover:text-[#0284c7] transition-colors flex items-center gap-1.5">
                  <span className="text-[#0284c7] font-bold">›</span> Bidang Kerja
                </button>
              </li>
              <li>
                <button onClick={onNavigateRegister} className="text-[#0284c7] font-extrabold hover:underline flex items-center gap-1.5">
                  <span className="text-[#0284c7] font-bold">›</span> Form Pengajuan Magang
                </button>
              </li>
            </ul>
          </div>

          <div className="space-y-3">
            <h4 className="text-xs font-black text-[#0f172a] uppercase tracking-widest border-b border-[#bae6fd]/60 pb-2">
              KONTAK & ALAMAT
            </h4>
            <ul className="space-y-2.5 text-xs text-[#64748b] leading-relaxed font-medium">
              <li className="flex items-start gap-2">
                <span className="mt-0.5">📞</span>
                <a
                  href="tel:+625262023169"
                  className="hover:text-[#0284c7] transition-colors"
                >
                  +62526-2023169
                </a>
              </li>
              <li className="flex items-start gap-2">
                <span className="mt-0.5">💬</span>
                <a
                  href="https://wa.me/6285166610637"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="hover:text-[#16a34a] transition-colors font-semibold"
                >
                  +62851 6661 0637
                </a>
              </li>
              <li className="flex items-start gap-2">
                <span className="mt-0.5">✉</span>
                <a
                  href="mailto:diskominfo@tabalongkab.go.id"
                  className="hover:text-[#0284c7] transition-colors"
                >
                  diskominfo@tabalongkab.go.id
                </a>
              </li>
              <li className="flex items-start gap-2">
                <span className="mt-0.5">💬</span>
                <a
                  href="https://wa.me/6285147786469"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="hover:text-[#16a34a] transition-colors font-semibold"
                >
                  +6285147786469
                </a>
              </li>
              <li className="flex items-start gap-2">
                <span className="mt-0.5">📍</span>
                <div>
                  <span className="font-bold text-[#0f172a]">Alamat Kantor:</span>{' '}
                  <a
                    href="https://www.google.com/maps/search/?api=1&query=Jl.+Cempaka,+Tanjung,+Kec.+Tj.,+Kabupaten+Tabalong,+Kalimantan+Selatan+71513"
                    target="_blank"
                    rel="noopener noreferrer"
                    className="cursor-pointer hover:text-[#0284c7] transition-colors"
                  >
                      Jl. Cempaka, Tanjung, Kec. Tj., Kabupaten Tabalong, Kalimantan Selatan 71513
                  </a>
                </div>
              </li>
            </ul>
          </div>

          <div className="space-y-3">
            <h4 className="text-xs font-black text-[#0f172a] uppercase tracking-widest border-b border-[#bae6fd]/60 pb-2">
              JAM LAYANAN VERIFIKASI
            </h4>
            <div className="bg-white/80 border border-[#bae6fd]/60 rounded-2xl p-4 text-xs space-y-2">
              <div className="flex justify-between border-b border-[#bae6fd]/40 pb-2">
                <span className="text-[#64748b] font-medium">Senin - Kamis</span>
                <span className="font-bold text-[#0f172a]">08.00 - 16.00 WITA</span>
              </div>
              <div className="flex justify-between border-b border-[#bae6fd]/40 pb-2">
                <span className="text-[#64748b] font-medium">Jumat</span>
                <span className="font-bold text-[#0f172a]">08.00 - 11.30 WITA</span>
              </div>
              <div className="flex justify-between text-[#64748b] font-medium pt-0.5">
                <span>Sabtu - Minggu / Libur</span>
                <span className="text-[#ef4444] font-bold">Tutup</span>
              </div>
            </div>
          </div>

        </div>

        <div className="max-w-7xl mx-auto px-6 md:px-12 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs font-semibold text-[#64748b]">
          <p>© 2026 · DINAS KOMUNIKASI DAN INFORMATIKA TABALONG</p>
          
          <div className="flex items-center gap-4">
            <p className="text-[#0284c7] font-bold uppercase tracking-wider text-[11px]">
              PEMERINTAH KABUPATEN TABALONG
            </p>
            <button
              onClick={scrollToTop}
              title="Kembali ke atas"
              className="w-9 h-9 rounded-full bg-[#0284c7] hover:bg-[#0369a1] text-white font-black flex items-center justify-center shadow-md shadow-[#0284c7]/20 transition-transform hover:-translate-y-1 cursor-pointer"
            >
              ▲
            </button>
          </div>
        </div>
      </footer>

    </div>
  );
}
