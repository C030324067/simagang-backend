import React, { useEffect, useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { apiRequest } from '../api';
import { apiErrorMessage } from '../utils/apiErrorMessage';
import AutoDismissNotice from './AutoDismissNotice';

const defaultGradeScale = [
  { grade: 'A', min_score: 90, description: 'Sangat Baik' },
  { grade: 'B', min_score: 75, description: 'Baik' },
  { grade: 'C', min_score: 60, description: 'Cukup' },
  { grade: 'D', min_score: 0, description: 'Kurang' },
];

const legacyCriteria = (evaluation) => [
  ['score_discipline', 'Disiplin'],
  ['score_quality', 'Perilaku dan Sopan Santun'],
  ['score_initiative', 'Inisiatif'],
  ['score_teamwork', 'Motivasi'],
  ['score_softskill', 'Komunikasi dan Kerja Sama'],
].filter(([key]) => evaluation?.[key] !== null && evaluation?.[key] !== undefined)
  .map(([key, criteria]) => ({ criteria, score: evaluation[key], weight: 1, max_score: 100 }))
  .concat((evaluation?.technical_scores || []).map((item) => ({ ...item, weight: 1, max_score: 100 })));

export default function MentorFinalEvaluation({ interns, evaluations, onSaved }) {
  const [internId, setInternId] = useState('');
  const [metrics, setMetrics] = useState(null);
  const [criteriaScores, setCriteriaScores] = useState([]);
  const [gradeScale, setGradeScale] = useState(defaultGradeScale);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');

  const selectedIntern = interns.find((intern) => String(intern.intern_id || intern.id) === String(internId));
  const selectedEvaluation = evaluations.find((evaluation) => (
    String(evaluation.internApplication?.user_id || evaluation.intern?.id || evaluation.intern_id) === String(internId)
  ));

  useEffect(() => {
    if (!internId) {
      setMetrics(null);
      return undefined;
    }

    let active = true;
    setLoading(true);
    apiRequest(`/evaluations/metrics/${encodeURIComponent(internId)}`).then((response) => {
      if (!active) return;
      if (response.success) setMetrics(response.data);
      else {
        setMetrics(null);
        setMessage(apiErrorMessage(response, 'Metrik peserta gagal dimuat.'));
      }
    }).catch(() => {
      if (active) setMessage('Metrik peserta gagal dimuat.');
    }).finally(() => {
      if (active) setLoading(false);
    });
    return () => { active = false; };
  }, [internId]);

  useEffect(() => {
    let active = true;
    const evaluation = evaluations.find((item) => (
      String(item.internApplication?.user_id || item.intern?.id || item.intern_id) === String(internId)
    ));

    if (evaluation) {
      setCriteriaScores((evaluation.criteria_scores?.length ? evaluation.criteria_scores : legacyCriteria(evaluation))
        .map((item) => ({ ...item, score: item.score ?? '', weight: item.weight ?? 1, max_score: item.max_score ?? 100 })));
      setGradeScale(evaluation.grade_scale?.length ? evaluation.grade_scale : defaultGradeScale);
    } else if (selectedIntern?.application_id) {
      setCriteriaScores([]);
      setGradeScale(defaultGradeScale);
      apiRequest(`/evaluations/rubric/${encodeURIComponent(selectedIntern.application_id)}`).then((response) => {
        if (!active || !response.success || !response.data) return;
        setCriteriaScores((response.data.criteria || []).map((item) => ({ ...item, score: '' })));
        setGradeScale(response.data.grade_scale?.length ? response.data.grade_scale : defaultGradeScale);
      });
    } else {
      setCriteriaScores([]);
      setGradeScale(defaultGradeScale);
    }

    return () => { active = false; };
  }, [internId, evaluations, selectedIntern?.application_id]);

  const submit = async (event) => {
    event.preventDefault();
    if (criteriaScores.length === 0) {
      setMessage('Tambahkan kriteria dari standar institusi peserta sebelum menyimpan nilai.');
      return;
    }
    setSaving(true);
    setMessage('');
    try {
      const response = await apiRequest('/evaluations', {
        method: 'POST',
        body: JSON.stringify({
          intern_id: internId,
          criteria_scores: criteriaScores.map((item) => ({
            criteria: item.criteria.trim(),
            score: Number(item.score),
            weight: Number(item.weight),
            max_score: Number(item.max_score),
          })),
          grade_scale: gradeScale.map((item) => ({
            grade: item.grade.trim(),
            min_score: Number(item.min_score),
            description: item.description.trim(),
          })),
        }),
      });
      setMessage(response.success ? response.message || 'Evaluasi tersimpan.' : apiErrorMessage(response, 'Evaluasi gagal disimpan.'));
      if (response.success) await onSaved?.();
    } finally {
      setSaving(false);
    }
  };

  const institution = selectedIntern?.institution
    || selectedIntern?.application?.institution_name
    || 'Pilih peserta untuk melihat institusi';
  const completion = internId ? Number(metrics?.logbook_completion_percentage ?? 0) : null;
  const stats = internId ? [
    ['Total Tugas', metrics?.total_tasks],
    ['Tugas Selesai', metrics?.completed_tasks],
    ['Sedang Dikerjakan', metrics?.in_progress_tasks],
    ['Perlu Revisi', metrics?.revision_tasks],
  ] : [
    ['Total Tugas', null],
    ['Tugas Selesai', null],
    ['Sedang Dikerjakan', null],
    ['Perlu Revisi', null],
  ];

  return (
    <section id="mentor-evaluation-form" className="rounded-3xl border border-slate-200/80 bg-white p-5 shadow-xs sm:p-7">
      <h2 className="mb-5 text-lg font-extrabold text-[#0F2942]">Daftar Evaluasi Kinerja</h2>
      {message && <AutoDismissNotice as="p" watch={message} role="status" className="mb-4 rounded-xl bg-blue-50 p-3 text-sm text-blue-800">{message}</AutoDismissNotice>}

      <div className="space-y-5 rounded-2xl border border-slate-200/80 p-4 sm:p-5">
        <div>
          <label htmlFor="mentor-evaluation-intern" className="mb-2 block text-xs font-bold text-slate-700">Peserta magang</label>
          <div className="flex items-center gap-3">
            <select
              id="mentor-evaluation-intern"
              required
              value={internId}
              onChange={(event) => setInternId(event.target.value)}
              className="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
            >
              <option value="">Pilih peserta</option>
              {interns.map((intern) => (
                <option key={intern.intern_id || intern.id} value={intern.intern_id || intern.id}>{intern.name}</option>
              ))}
            </select>
            <span className="max-w-[58%] rounded-xl bg-indigo-50 px-4 py-2.5 text-xs font-semibold text-indigo-600">
              {internId ? institution : 'Pilih peserta untuk melihat institusi'}
            </span>
          </div>
          {interns.length === 0 && <p className="mt-2 text-xs text-amber-700">Belum ada peserta magang yang dapat dinilai.</p>}
        </div>

        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          {stats.map(([label, value]) => (
            <div key={label} className="rounded-xl border border-slate-200/80 p-3.5">
              <p className="text-[11px] font-medium text-slate-500">{label}</p>
              <strong className="mt-1 block text-xl font-extrabold text-[#0F2942]">
                {internId ? (loading ? '—' : value ?? 0) : '—'}
              </strong>
            </div>
          ))}
        </div>

        <div className="space-y-2 rounded-xl border border-slate-200/80 p-4">
          <div className="flex items-center justify-between gap-3">
            <span className="text-sm font-bold text-[#0F2942]">Kelengkapan jurnal kerja</span>
            <strong className="text-sm font-extrabold text-[#0F2942]">{internId ? `${completion ?? 0}%` : '-'}</strong>
          </div>
          <div className="h-1.5 w-full overflow-hidden rounded-full bg-indigo-100">
            <div
              className="h-full rounded-full bg-[#4F46E5] transition-all"
              style={{ width: `${internId ? Math.min(100, completion || 0) : 0}%` }}
            />
          </div>
          <p className="text-xs text-slate-400">
            {!internId
              ? 'Pilih peserta untuk melihat kelengkapan jurnal kerja.'
              : `${metrics?.filled_working_days ?? 0} dari ${metrics?.total_working_days ?? 0} hari kerja terisi.`}
          </p>
        </div>

        {internId && (
          <form onSubmit={submit} className="space-y-4">
            <section className="space-y-4 rounded-xl border border-slate-200/80 p-5">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <h3 className="text-sm font-extrabold text-[#0F2942]">Kriteria Penilaian Institusi</h3>
                  <p className="mt-1 text-xs text-slate-500">Gunakan aspek, bobot, skala nilai, dan predikat dari {institution}. Template ini akan digunakan kembali untuk peserta dari institusi yang sama.</p>
                </div>
                <button
                  type="button"
                  disabled={criteriaScores.length >= 30}
                  onClick={() => setCriteriaScores((previous) => [...previous, { criteria: '', score: '', weight: 1, max_score: 100 }])}
                  className="shrink-0 rounded-xl bg-indigo-50 px-3.5 py-2 text-xs font-bold text-indigo-600 transition hover:bg-indigo-100 disabled:cursor-not-allowed disabled:opacity-50"
                >
                  <span className="inline-flex items-center gap-1"><Plus className="h-3.5 w-3.5" /> Tambah Kriteria</span>
                </button>
              </div>
              <div className="space-y-2">
                {criteriaScores.map((item, index) => (
                  <div key={index} className="grid gap-2 sm:grid-cols-[minmax(160px,1fr)_110px_110px_100px_auto]">
                    <input
                      required
                      maxLength={255}
                      aria-label={`Nama kriteria ${index + 1}`}
                      placeholder="Nama kriteria institusi"
                      value={item.criteria}
                      onChange={(event) => setCriteriaScores((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, criteria: event.target.value } : row))}
                      className="min-w-0 rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"
                    />
                    <input
                      required
                      type="number"
                      min="0"
                      max={item.max_score || 100}
                      step="0.01"
                      placeholder="Nilai"
                      aria-label={`Nilai kriteria ${index + 1}`}
                      value={item.score}
                      onChange={(event) => setCriteriaScores((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, score: event.target.value } : row))}
                      className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"
                    />
                    <input
                      required
                      type="number"
                      min="0.01"
                      max="1000"
                      step="0.01"
                      aria-label={`Skala maksimum kriteria ${index + 1}`}
                      value={item.max_score}
                      onChange={(event) => setCriteriaScores((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, max_score: event.target.value } : row))}
                      className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"
                      placeholder="Skala"
                      title="Nilai maksimum"
                    />
                    <input
                      required
                      type="number"
                      min="0.01"
                      max="1000"
                      step="0.01"
                      aria-label={`Bobot kriteria ${index + 1}`}
                      value={item.weight}
                      onChange={(event) => setCriteriaScores((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, weight: event.target.value } : row))}
                      className="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm"
                      placeholder="Bobot"
                      title="Bobot"
                    />
                    <button
                      type="button"
                      onClick={() => setCriteriaScores((previous) => previous.filter((_, rowIndex) => rowIndex !== index))}
                      aria-label={`Hapus kriteria ${index + 1}`}
                      className="inline-flex items-center justify-center rounded-xl border border-slate-200 px-3 text-slate-400 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  </div>
                ))}
              </div>
              <p className="text-[11px] text-slate-400">Kolom nilai maksimum dan bobot mengikuti format rubrik institusi. Nilai akhir dihitung sebagai rata-rata tertimbang setelah setiap nilai dinormalisasi terhadap skala maksimumnya.</p>
            </section>

            <section className="space-y-3 rounded-xl border border-slate-200/80 p-5">
              <div>
                <h3 className="text-sm font-extrabold text-[#0F2942]">Acuan Predikat Institusi</h3>
                <p className="mt-1 text-xs text-slate-500">Atur batas nilai minimum dan sebutan sesuai pedoman institusi.</p>
              </div>
              {gradeScale.map((item, index) => (
                <div key={index} className="grid gap-2 sm:grid-cols-[100px_120px_1fr]">
                  <input required aria-label={`Predikat ${index + 1}`} maxLength={10} value={item.grade} onChange={(event) => setGradeScale((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, grade: event.target.value } : row))} className="rounded-xl border border-slate-200 px-3 py-2 text-sm" />
                  <input required aria-label={`Nilai minimum predikat ${index + 1}`} type="number" min="0" max="100" step="0.01" value={item.min_score} onChange={(event) => setGradeScale((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, min_score: event.target.value } : row))} className="rounded-xl border border-slate-200 px-3 py-2 text-sm" />
                  <input required aria-label={`Sebutan predikat ${index + 1}`} maxLength={100} value={item.description} onChange={(event) => setGradeScale((previous) => previous.map((row, rowIndex) => rowIndex === index ? { ...row, description: event.target.value } : row))} className="rounded-xl border border-slate-200 px-3 py-2 text-sm" />
                </div>
              ))}
            </section>

            <div className="flex justify-end">
              <button
                disabled={saving || loading || !metrics || criteriaScores.length === 0}
                type="submit"
                className="rounded-xl bg-[#4F46E5] px-6 py-3 text-xs font-bold text-white shadow-xs transition hover:bg-[#4338CA] disabled:cursor-not-allowed disabled:opacity-50"
              >
                {saving ? 'Menyimpan...' : selectedEvaluation ? 'Perbarui Evaluasi' : 'Simpan Evaluasi Akhir'}
              </button>
            </div>
          </form>
        )}
      </div>
    </section>
  );
}
