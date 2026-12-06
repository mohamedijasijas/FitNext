import React, { useState } from 'react';

export function Icon({ name = 'arrow', size = 20, ...rest }) {
  const paths = { library: 'M4 3h6v18H4zM10 5h5v16h-5M17 4l4 16-4 1-4-16z', arrow: 'M5 12h14m-5-5 5 5-5 5', grid: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z', gym: 'M4 9v6m3-9v12m10-12v12m3-9v6M7 12h10', user: 'M20 21v-2a7 7 0 0 0-14 0v2M15.5 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0', check: 'm5 12 4 4L19 6', exit: 'M9 4H4v16h5m5-12 4 4-4 4m-5-4h9', calendar: 'M4 5h16v15H4zM8 2v6m8-6v6M4 10h16', chart: 'M4 20V4m0 16h17M8 15l4-5 4 2 5-7', message: 'M21 4H3v13h5v4l5-4h8z', clock: 'M12 8v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0', plus: 'M12 5v14M5 12h14', refresh: 'M20 7v5h-5M4 17v-5h5M5 8a8 8 0 0 1 14-2l1 1M4 17l1 1a8 8 0 0 0 14-2', chevron: 'm9 6 6 6-6 6', shield: 'm12 2 8 4v6c0 5-8 10-8 10s-8-5-8-10V6z', eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12m13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0' };
  return <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...rest}><path d={paths[name] || paths.arrow}/></svg>;
}

export function Alert({ error, success, children }) { if (!error && !success && !children) return null; return <div className={`alert ${success ? 'success' : ''}`} role={error ? 'alert' : 'status'}>{error?.message || success || children}</div>; }

export function Field({ label, error, ...props }) { const id = props.name || label.replaceAll(' ', '-'); return <div className="field"><label htmlFor={id}>{label}</label><input id={id} {...props} aria-invalid={!!error} aria-describedby={error ? `${id}-error` : undefined}/>{error && <small className="field-error" id={`${id}-error`}>{error[0]}</small>}</div>; }

export function Password({ label = 'Password', name = 'password', error, ...props }) { const [visible, setVisible] = useState(false); return <div className="field"><label htmlFor={name}>{label}</label><span className="password-wrap"><input id={name} name={name} type={visible ? 'text' : 'password'} {...props} aria-invalid={!!error} aria-describedby={error ? `${name}-error` : undefined}/><button type="button" aria-label={visible ? `Hide ${label.toLowerCase()}` : `Show ${label.toLowerCase()}`} onClick={() => setVisible(!visible)}><Icon name="eye" size={18}/></button></span>{error && <small className="field-error" id={`${name}-error`}>{error[0]}</small>}</div>; }

export function Submit({ busy, children }) { return <button className="button primary full" disabled={busy}>{busy ? <><span className="spinner"/> Please wait</> : <>{children}<Icon name="arrow" size={18}/></>}</button>; }

export function Skeleton({ cards = 3 }) { return <div className="skeleton-area" role="status" aria-label="Loading content"><span className="sr-only">Loading content</span><div className="skeleton skeleton-heading"/><div className="stats">{Array.from({ length: cards }, (_, i) => <div key={i} className="skeleton skeleton-card"/>)}</div><div className="skeleton skeleton-panel"/></div>; }

export function PageHeading({ kicker, title, subtitle, children }) { return <div className="page-heading"><div><span className="eyebrow">{kicker}</span><h1>{title}</h1>{subtitle && <p className="muted">{subtitle}</p>}</div>{children}</div>; }

export function Empty({ icon = 'calendar', title, children }) { return <div className="empty"><span className="empty-icon"><Icon name={icon} size={25}/></span><h3>{title}</h3><p>{children}</p></div>; }
