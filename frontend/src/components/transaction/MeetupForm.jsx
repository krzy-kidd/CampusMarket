import { useState } from 'react'
import { Button, FormField, TextInput } from '../ui.jsx'

function localToday() {
  const date = new Date()
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

export function MeetupForm({ meetup, setMeetup, campusLocations, performAction, busy, ownMeetupConfirmed, rescheduling = false }) {
  const [confirmedDate, setConfirmedDate] = useState(null)
  const [confirmedTime, setConfirmedTime] = useState(null)
  const dateConfirmed = Boolean(meetup.meetup_date) && confirmedDate === meetup.meetup_date
  const timeConfirmed = Boolean(meetup.meetup_time) && confirmedTime === meetup.meetup_time
  const usingCampusLocation = meetup.meetup_location_id !== '' && meetup.meetup_location_id !== 'other'

  return (
    <form
      className="transaction-form"
      onSubmit={(event) => {
        event.preventDefault()
        performAction('meetup', {
          ...meetup,
          meetup_location_id: usingCampusLocation ? meetup.meetup_location_id : null,
          meetup_location: usingCampusLocation ? null : meetup.meetup_location,
        })
      }}
    >
      <div className="form-grid">
        <div className="ui-field meetup-confirm-field">
          <label className="ui-field-label" htmlFor="meetup-date">Meetup date</label>
          <TextInput
            id="meetup-date"
            type="date"
            name="meetup_date"
            min={localToday()}
            value={meetup.meetup_date}
            onChange={(event) => {
              setMeetup({ ...meetup, meetup_date: event.target.value })
              setConfirmedDate(null)
            }}
            required
          />
          <Button type="button" variant="secondary" disabled={busy || !meetup.meetup_date} onClick={() => setConfirmedDate(meetup.meetup_date)}>
            {dateConfirmed ? 'Date confirmed' : 'Confirm date'}
          </Button>
        </div>
        <div className="ui-field meetup-confirm-field">
          <label className="ui-field-label" htmlFor="meetup-time">Meetup time</label>
          <TextInput
            id="meetup-time"
            type="time"
            name="meetup_time"
            value={meetup.meetup_time}
            onChange={(event) => {
              setMeetup({ ...meetup, meetup_time: event.target.value })
              setConfirmedTime(null)
            }}
            required
          />
          <Button type="button" variant="secondary" disabled={busy || !meetup.meetup_time} onClick={() => setConfirmedTime(meetup.meetup_time)}>
            {timeConfirmed ? 'Time confirmed' : 'Confirm time'}
          </Button>
        </div>
      </div>
      <div className="ui-field">
        <label className="ui-field-label" htmlFor="meetup-location">Public campus meetup location</label>
        <select
          id="meetup-location"
          name="meetup_location_id"
          value={meetup.meetup_location_id}
          onChange={(event) => {
            const nextLocationId = event.target.value
            const choosingCampus = nextLocationId !== '' && nextLocationId !== 'other'
            setMeetup({
              ...meetup,
              meetup_location_id: nextLocationId,
              meetup_location: choosingCampus ? '' : meetup.meetup_location,
            })
          }}
          required={!usingCampusLocation && !meetup.meetup_location}
        >
          <option value="">Choose a public campus spot or enter another spot</option>
          {campusLocations.map((location) => (
            <option key={location.id} value={location.id}>
              {location.name} · {location.zone}{location.description ? ` — ${location.description}` : ''}
            </option>
          ))}
          <option value="other">Other public campus spot</option>
        </select>
      </div>
      {!usingCampusLocation && (
        <FormField label="Other public campus location">
          <TextInput
            name="meetup_location"
            value={meetup.meetup_location}
            onChange={(event) => setMeetup({ ...meetup, meetup_location: event.target.value })}
            placeholder="Describe a public, well-lit campus location"
            maxLength="255"
            minLength="3"
            required
          />
        </FormField>
      )}
      <Button type="submit" disabled={busy || !dateConfirmed || !timeConfirmed}>
        {busy ? 'Saving…' : rescheduling ? 'Propose new meetup' : ownMeetupConfirmed ? 'Update meetup details' : 'Confirm meetup details'}
      </Button>
    </form>
  )
}
