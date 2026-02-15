const e = React.createElement;

function GlassGovApp() {
  const [activeTab, setActiveTab] = React.useState('guide');
  const [statusMessage, setStatusMessage] = React.useState('');

  // your agency data here
  // same arrays you already have

  return e('main', null,
    e('h1', null, 'Wisconsin Open Records Tool'),
    // the rest of your app
  );
}

const rootEl = document.getElementById('glassgov-records-app');
if (rootEl) {
  const root = ReactDOM.createRoot(rootEl);
  root.render(e(GlassGovApp));
}
