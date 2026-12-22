import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api.js';
import { useSession } from '../session.jsx';
import { Field, Select, Chips, StenoCard, Alert } from '../components/ui.jsx';
import AiSearch from '../components/AiSearch.jsx';
import { Link } from 'react-router-dom';

const KEYS = ['gender', 'state', 'district', 'language', 'qualification', 'availability', 'minShorthand', 'minExperience', 'maxSalary', 'verified', 'q', 'sort', 'page'];

export default function Search() {
  const { meta, user } = useSession();
  const [params, setParams] = useSearchParams();
  const f = Object.fromEntries(KEYS.map((k) => [k, params.get(k) || '']));
  const [areas, setAreas] = useState([]);
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [showFilters, setShowFilters] = useState(false);

  const set = (patch) => {
    const next = { ...f, page: '', ...patch };
    setParams(Object.fromEntries(Object.entries(next).filter(([, v]) => v)), { replace: true });
  };

  useEffect(() => {
    if (!f.state) return setAreas([]);
    api('/meta/areas', { query: { state: f.state } }).then(setAreas).catch(() => setAreas([]));
  }, [f.state]);

  const key = params.toString();
  useEffect(() => {
    setError('');
    api('/stenos', { query: { ...f, pageSize: 12 } }).then(setData).catch((e) => setError(e.message));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);

  const page = Number(f.page) || 1;
  const pages = data ? Math.ceil(data.total / data.pageSize) : 0;

  return (
    <>
      <section className="hero">
        <h1>Hire qualified stenographers near you</h1>
        <p>Search verified shorthand professionals by gender, state and area — for courts, law firms, offices and government departments.</p>
        <form className="searchbar" onSubmit={(e) => { e.preventDefault(); set({ q: new FormData(e.target).get('q') }); }}>
          <input name="q" defaultValue={f.q} placeholder="Search by name, city or skill" aria-label="Search" />
          <button className="btn">Search</button>
        </form>
        <AiSearch onFilters={(filters) => setParams(Object.fromEntries(Object.entries(filters).filter(([, v]) => v != null && v !== '').map(([k, v]) => [k, String(v)])), { replace: true })} />
      </section>

      <div className="search-layout">
        <aside className={`filters card ${showFilters ? 'open' : ''}`}>
          <div className="row between"><h2>Filters</h2><button className="link" onClick={() => setParams({}, { replace: true })}>Clear all</button></div>
          <Field label="Gender">
            <Chips options={[['', 'Any'], ['male', 'Male'], ['female', 'Female']]} value={f.gender} onChange={(v) => set({ gender: v })} />
          </Field>
          <Field label="State / UT">
            <Select value={f.state} onChange={(v) => set({ state: v, district: '' })} options={meta?.states || []} placeholder="All states" />
          </Field>
          <Field label="District / area">
            <Select value={f.district} onChange={(v) => set({ district: v })} disabled={!f.state}
              options={areas.map((a) => [a.district, `${a.district} (${a.count})`])} placeholder={f.state ? 'All areas' : 'Choose a state first'} />
          </Field>
          <Field label="Shorthand language">
            <Select value={f.language} onChange={(v) => set({ language: v })} options={meta?.languages || []} placeholder="Any language" />
          </Field>
          <Field label="Qualification">
            <Select value={f.qualification} onChange={(v) => set({ qualification: v })} options={meta?.qualifications || []} placeholder="Any qualification" />
          </Field>
          <Field label="Job type">
            <Select value={f.availability} onChange={(v) => set({ availability: v })} options={meta?.availability || []} placeholder="Any" />
          </Field>
          <Field label="Min. shorthand speed">
            <Select value={f.minShorthand} onChange={(v) => set({ minShorthand: v })} options={[80, 100, 120, 140].map((n) => [String(n), `${n}+ wpm`])} placeholder="Any speed" />
          </Field>
          <Field label="Min. experience">
            <Select value={f.minExperience} onChange={(v) => set({ minExperience: v })} options={[1, 3, 5, 10].map((n) => [String(n), `${n}+ years`])} placeholder="Any" />
          </Field>
          <Field label="Max. salary (₹ / month)">
            <input key={f.maxSalary} type="number" min="0" step="1000" defaultValue={f.maxSalary} onBlur={(e) => set({ maxSalary: e.target.value })} placeholder="No limit" />
          </Field>
          <label className="check"><input type="checkbox" checked={f.verified === '1'} onChange={(e) => set({ verified: e.target.checked ? '1' : '' })} /> Verified only</label>
          <button className="btn block only-mobile" onClick={() => setShowFilters(false)}>Show results</button>
        </aside>

        <section className="results">
          <div className="row between toolbar">
            <button className="btn ghost sm only-mobile" onClick={() => setShowFilters(true)}>⚙ Filters</button>
            <span className="muted">{data ? `${data.total} stenographer${data.total === 1 ? '' : 's'} found` : 'Loading…'}</span>
            {meta?.ai && user?.role === 'employer' && data?.total > 0 && (
              <Link className="btn ghost sm" to={`/match?${params.toString()}`}>✨ Rank for my job</Link>
            )}
            <Select value={f.sort} onChange={(v) => set({ sort: v })} aria-label="Sort"
              options={[['', 'Best match'], ['speed', 'Fastest shorthand'], ['experience', 'Most experienced'], ['rating', 'Top rated'], ['salary', 'Lowest salary'], ['recent', 'Recently updated']]} />
          </div>
          <Alert>{error}</Alert>
          {data?.results.length === 0 && <div className="empty card">No stenographers match these filters. Try a nearby area or remove a filter.</div>}
          <div className="cards">{data?.results.map((s) => <StenoCard key={s.id} s={s} />)}</div>
          {pages > 1 && (
            <div className="pager">
              <button className="btn ghost sm" disabled={page <= 1} onClick={() => set({ page: String(page - 1) })}>← Previous</button>
              <span>Page {page} of {pages}</span>
              <button className="btn ghost sm" disabled={page >= pages} onClick={() => set({ page: String(page + 1) })}>Next →</button>
            </div>
          )}
        </section>
      </div>
    </>
  );
}
