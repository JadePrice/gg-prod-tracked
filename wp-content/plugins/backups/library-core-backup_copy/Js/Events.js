document.addEventListener('DOMContentLoaded', function() {
  const calendarEl = document.getElementById('calendar');
  if (!calendarEl) return;

  // Create modal if it doesn't exist
  let modal = document.getElementById('event-modal');
  if (!modal) {
    modal = document.createElement('div');
    modal.id = 'event-modal';
    modal.innerHTML = `
      <div class="event-modal-content"></div>
      <button id="event-modal-close">&times;</button>
    `;
    document.body.appendChild(modal);
  }

  const modalContent = modal.querySelector('.event-modal-content');
  const modalClose = modal.querySelector('#event-modal-close');
  modalClose.addEventListener('click', () => modal.style.display = 'none');

  // Helper to create calendar event object
  const createEvent = (title, start, end, extendedProps) => ({
    title,
    start,
    end: end || null,
    url: null,
    extendedProps
  });

  // Fetch TEC events
  const fetchTECEvents = fetch('/wp-json/ue/v1/events')
    .then(res => res.json())
    .then(data => data.map(ev => {
      let title = ev.title;
      if(ev.canceled) title += ' ⚠️ Canceled';
      else if(ev.virtual && ev.hybrid) title += ' 🌐 Hybrid';
      else if(ev.virtual) title += ' 🌐 Virtual';

      return createEvent(title, ev.datetime, ev.end_datetime, {
        location: ev.location,
        jurisdiction: ev.jurisdiction,
        agenda: ev.agenda_url,
        minutes: ev.minutes_url,
        video: ev.video_url,
        ical: ev.ical_url,
        description: ev.description || ''
      });
    }));

  // Fetch Library items
  const fetchLibraryItems = fetch('/wp-json/wp/v2/library_item?per_page=50')
    .then(res => res.json())
    .then(data => data.map(item => {
      return createEvent(item.title.rendered, item.meta?.date || null, null, {
        description: item.meta?.summary || '',
        location: item.meta?.location || '',
        documents: item.meta?.documents || []
      });
    }));

  Promise.all([fetchTECEvents, fetchLibraryItems])
    .then(results => {
      const events = [...results[0], ...results[1]];

      const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: {
          left: 'prev,next today',
          center: 'title',
          right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        events: events,
        eventDidMount: function(info) {
          if(info.event.extendedProps.location){
            info.el.setAttribute('title', info.event.extendedProps.location);
          }
        },
        eventClick: function(info){
          info.jsEvent.preventDefault();

          // Build modal content
          let documentsHTML = '';
          if(info.event.extendedProps.documents){
            documentsHTML = `<div class="library-card-documents">`;
            info.event.extendedProps.documents.forEach(doc => {
              documentsHTML += `<a class="library-doc-btn" href="${doc.url}" target="_blank">${doc.name}</a>`;
            });
            documentsHTML += `</div>`;
          }

          modalContent.innerHTML = `
            <div class="library-card">
              <div class="library-card-content">
                <h2 class="library-card-title">${info.event.title}</h2>
                <ul class="event-meta">
                  ${info.event.extendedProps.location ? `<li>Location: ${info.event.extendedProps.location}</li>` : ''}
                  ${info.event.extendedProps.jurisdiction ? `<li>Jurisdiction: ${info.event.extendedProps.jurisdiction}</li>` : ''}
                  ${info.event.start ? `<li>Date: ${info.event.start.toLocaleString()}</li>` : ''}
                  ${info.event.end ? `<li>Ends: ${info.event.end.toLocaleString()}</li>` : ''}
                  ${info.event.extendedProps.agenda ? `<li><a href="${info.event.extendedProps.agenda}" target="_blank">Agenda</a></li>` : ''}
                  ${info.event.extendedProps.minutes ? `<li><a href="${info.event.extendedProps.minutes}" target="_blank">Minutes</a></li>` : ''}
                  ${info.event.extendedProps.video ? `<li><a href="${info.event.extendedProps.video}" target="_blank">Video</a></li>` : ''}
                  ${info.event.extendedProps.ical ? `<li><a href="${info.event.extendedProps.ical}" target="_blank">iCal</a></li>` : ''}
                </ul>
                <div class="event-description">${info.event.extendedProps.description || ''}</div>
                ${documentsHTML}
              </div>
            </div>
          `;
          modal.style.display = 'flex';
        }
      });

      calendar.render();
    })
    .catch(err => console.error('Failed to load events or library items:', err));
});