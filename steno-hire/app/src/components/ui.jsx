import { Link } from 'react-router-dom';
import { cap, inr } from '../api.js';

export function Field({ label, hint, children }) {
  return (
    <label className="field">
      <span>{label}</span>
      {children}
      {hint && <small className="hint">{hint}</small>}
    </label>
  );
}

export function Select({ value, onChange, options, placeholder, ...rest }) {
  return (
    <select value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...rest}>
      {placeholder !== undefined && <option value="">{placeholder}</option>}
      {options.map((o) => {
        const [v, l] = Array.isArray(o) ? o : [o, cap(o)];
        return <option key={v} value={v}>{l}</option>;
      })}
    </select>
  );
}

export function Chips({ options, value, onChange, multi = false }) {
  const isOn = (o) => (multi ? value.includes(o) : value === o);
  const toggle = (o) => (multi ? onChange(isOn(o) ? value.filter((x) => x !== o) : [...value, o]) : onChange(o));
  return (
    <div className="chips">
      {options.map((o) => {
        const [v, l] = Array.isArray(o) ? o : [o, o];
        return <button type="button" key={v} className={isOn(v) ? 'chip on' : 'chip'} onClick={() => toggle(v)}>{l}</button>;
      })}
    </div>
  );
}

export const Alert = ({ kind = 'error', children }) => (children ? <div className={`alert ${kind}`}>{children}</div> : null);

export function Stars({ avg, count }) {
  if (!count) return <span className="muted">No reviews yet</span>;
  return <span className="stars" title={`${avg} out of 5`}>★ {avg} <span className="muted">({count})</span></span>;
}

export function Avatar({ name, gender }) {
  const initials = name.split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase();
  return <div className={`avatar ${gender}`} aria-hidden="true">{initials}</div>;
}

export function StenoCard({ s }) {
  return (
    <Link to={`/stenos/${s.id}`} className="card steno-card">
      <div className="row">
        <Avatar name={s.name} gender={s.gender} />
        <div className="grow">
          <h3>{s.name} {s.verified && <span className="badge ok" title="Qualifications checked by admin">✔ Verified</span>}</h3>
          <div className="muted">{cap(s.gender)} · {[s.city, s.district].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(', ')}, {s.state}</div>
        </div>
      </div>
      <div className="stats">
        <div><b>{s.shorthandWpm}</b><small>Shorthand wpm</small></div>
        <div><b>{s.typingWpm}</b><small>Typing wpm</small></div>
        <div><b>{s.experienceYears}</b><small>Years exp.</small></div>
      </div>
      <div className="tags">
        {s.languages.map((l) => <span key={l} className="tag">{l}</span>)}
        <span className="tag alt">{cap(s.availability)}</span>
      </div>
      <div className="row between foot">
        <Stars {...s.rating} />
        <span>{inr(s.expectedSalary)}<small className="muted">/month</small></span>
      </div>
    </Link>
  );
}
