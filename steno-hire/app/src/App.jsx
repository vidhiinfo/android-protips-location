import { Routes, Route, NavLink, Link, useNavigate, Navigate } from 'react-router-dom';
import { useSession } from './session.jsx';
import Search from './pages/Search.jsx';
import StenoDetail from './pages/StenoDetail.jsx';
import Login from './pages/Login.jsx';
import Register from './pages/Register.jsx';
import Profile from './pages/Profile.jsx';
import Requests from './pages/Requests.jsx';
import Admin from './pages/Admin.jsx';
import Match from './pages/Match.jsx';

function Protected({ roles, children }) {
  const { user, ready } = useSession();
  if (!ready) return null;
  if (!user) return <Navigate to="/login" replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to="/" replace />;
  return children;
}

export default function App() {
  const { user, signOut, ready, meta } = useSession();
  const nav = useNavigate();
  const links = [
    { to: '/', label: 'Find Stenos', icon: '🔍', end: true },
    ...(user?.role === 'employer' && meta?.ai ? [{ to: '/match', label: 'AI Match', icon: '✨' }] : []),
    ...(user ? [{ to: '/requests', label: user.role === 'steno' ? 'Job Offers' : 'Requests', icon: '📨' }] : []),
    ...(user ? [{ to: '/profile', label: user.role === 'steno' ? 'My Profile' : 'Account', icon: '👤' }] : []),
    ...(user?.role === 'admin' ? [{ to: '/admin', label: 'Admin', icon: '🛡️' }] : []),
  ];

  return (
    <div className="shell">
      <header className="topbar">
        <Link to="/" className="brand"><img src="/icon.svg" alt="" /> StenoHire</Link>
        <nav className="topnav">
          {links.map((l) => <NavLink key={l.to} to={l.to} end={l.end}>{l.label}</NavLink>)}
        </nav>
        <div className="account">
          {ready && (user ? (
            <>
              <span className="who">{user.name}<small>{user.role === 'steno' ? 'Stenographer' : user.role === 'admin' ? 'Admin' : 'Employer'}</small></span>
              <button className="btn ghost sm" onClick={async () => { await signOut(); nav('/'); }}>Log out</button>
            </>
          ) : (
            <>
              <Link className="btn ghost sm" to="/login">Log in</Link>
              <Link className="btn sm" to="/register">Sign up</Link>
            </>
          ))}
        </div>
      </header>

      <main className="content">
        <Routes>
          <Route path="/" element={<Search />} />
          <Route path="/stenos/:id" element={<StenoDetail />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route path="/profile" element={<Protected><Profile /></Protected>} />
          <Route path="/requests" element={<Protected><Requests /></Protected>} />
          <Route path="/match" element={<Protected roles={['employer', 'admin']}><Match /></Protected>} />
          <Route path="/admin" element={<Protected roles={['admin']}><Admin /></Protected>} />
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </main>

      {/* Bottom tab bar on phones (and in the Android/iOS app) */}
      <nav className="tabbar">
        {links.map((l) => <NavLink key={l.to} to={l.to} end={l.end}><span>{l.icon}</span>{l.label}</NavLink>)}
        {!user && <NavLink to="/login"><span>🔑</span>Log in</NavLink>}
      </nav>
    </div>
  );
}
