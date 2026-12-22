import { Field, Select, Chips } from './ui.jsx';
import { useSession } from '../session.jsx';
import AiDraft from './AiDraft.jsx';

export const emptyProfile = {
  gender: '', state: '', district: '', city: '', languages: [], qualifications: [],
  shorthandWpm: '', typingWpm: '', experienceYears: '', availability: 'full-time', expectedSalary: '', about: '', isAvailable: true,
};

// Profile fields shared by sign-up and "My Profile".
export default function StenoForm({ value, onChange }) {
  const { meta, user } = useSession();
  if (!meta) return <p className="muted">Loading…</p>;
  const set = (k) => (v) => onChange({ ...value, [k]: v });
  const num = (k) => (e) => set(k)(e.target.value);
  return (
    <div className="grid2">
      <Field label="Gender *"><Chips options={[['male', 'Male'], ['female', 'Female'], ['other', 'Other']]} value={value.gender} onChange={set('gender')} /></Field>
      <Field label="Availability *"><Select value={value.availability} onChange={set('availability')} options={meta.availability} /></Field>
      <Field label="State / UT *"><Select required value={value.state} onChange={set('state')} options={meta.states} placeholder="Choose state" /></Field>
      <Field label="District / area *"><input required value={value.district} onChange={(e) => set('district')(e.target.value)} placeholder="e.g. Ludhiana" /></Field>
      <Field label="City / locality"><input value={value.city || ''} onChange={(e) => set('city')(e.target.value)} placeholder="e.g. Model Town" /></Field>
      <Field label="Expected salary (₹ / month)"><input type="number" min="0" value={value.expectedSalary ?? ''} onChange={num('expectedSalary')} /></Field>
      <Field label="Shorthand speed (wpm) *"><input required type="number" min="0" max="400" value={value.shorthandWpm} onChange={num('shorthandWpm')} /></Field>
      <Field label="Typing speed (wpm) *"><input required type="number" min="0" max="400" value={value.typingWpm} onChange={num('typingWpm')} /></Field>
      <Field label="Experience (years) *"><input required type="number" min="0" max="60" value={value.experienceYears} onChange={num('experienceYears')} /></Field>
      <Field label="Currently open to work">
        <Chips options={[['yes', 'Yes'], ['no', 'No']]} value={value.isAvailable ? 'yes' : 'no'} onChange={(v) => set('isAvailable')(v === 'yes')} />
      </Field>
      <div className="span2"><Field label="Shorthand languages *"><Chips multi options={meta.languages} value={value.languages} onChange={set('languages')} /></Field></div>
      <div className="span2"><Field label="Qualifications" hint="An admin checks your certificates before your profile shows the Verified badge."><Chips multi options={meta.qualifications} value={value.qualifications} onChange={set('qualifications')} /></Field></div>
      <div className="span2"><Field label="About you"><textarea rows="4" maxLength="2000" value={value.about || ''} onChange={(e) => set('about')(e.target.value)} placeholder="Courts, offices or departments you have worked with, special skills…" /></Field>
        {meta.ai && user?.role === 'steno' && (
          <AiDraft endpoint="/ai/about" label={value.about ? '✨ Improve with AI' : '✨ Write with AI'}
            placeholder="Optional: a few words about your work, in English or Hindi (e.g. 5 saal district court me judgment dictation)"
            build={(notes) => ({ notes, profile: value })} onResult={(r) => set('about')(r.about)} />
        )}
      </div>
    </div>
  );
}
