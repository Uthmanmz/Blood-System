import {
  useEffect,
  useRef,
} from 'react';

import '../styles/confirmDialog.css';


function ConfirmDialog({
  open,
  title,
  message,
  details = [],
  confirmLabel = 'Yes, Submit',
  cancelLabel = 'No, Edit',
  busy = false,
  onConfirm,
  onCancel,
}) {
  const dialogRef = useRef(null);


  useEffect(() => {
    if (!open) {
      return undefined;
    }

    const restore = document.activeElement;

    const previousOverflow =
      document.body.style.overflow;

    document.body.style.overflow =
      'hidden';

    dialogRef.current
      ?.querySelector(
        '.confirm-dialog-confirm'
      )
      ?.focus();

    return () => {
      document.body.style.overflow =
        previousOverflow;

      if (restore && restore.focus) {
        restore.focus();
      }
    };
  }, [open]);


  useEffect(() => {
    if (!open) {
      return undefined;
    }

    function handleKeyDown(event) {
      if (event.key === 'Escape') {
        if (!busy) {
          onCancel();
        }

        return;
      }

      if (event.key !== 'Tab') {
        return;
      }

      const focusable =
        dialogRef.current?.querySelectorAll(
          'button:not(:disabled)'
        );

      if (!focusable || !focusable.length) {
        return;
      }

      const first = focusable[0];

      const last =
        focusable[focusable.length - 1];

      if (
        event.shiftKey &&
        document.activeElement === first
      ) {
        event.preventDefault();
        last.focus();

        return;
      }

      if (
        !event.shiftKey &&
        document.activeElement === last
      ) {
        event.preventDefault();
        first.focus();
      }
    }

    document.addEventListener(
      'keydown',
      handleKeyDown
    );

    return () => {
      document.removeEventListener(
        'keydown',
        handleKeyDown
      );
    };
  }, [open, busy, onCancel]);


  if (!open) {
    return null;
  }


  return (
    <div
      className="confirm-backdrop"
      onClick={() => {
        if (!busy) {
          onCancel();
        }
      }}
    >

      <div
        className="confirm-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-dialog-title"
        aria-describedby="confirm-dialog-message"
        ref={dialogRef}
        onClick={(event) =>
          event.stopPropagation()
        }
      >

        <h2
          className="confirm-dialog-title"
          id="confirm-dialog-title"
        >
          {title}
        </h2>

        <p
          className="confirm-dialog-message"
          id="confirm-dialog-message"
        >
          {message}
        </p>


        {details.length > 0 && (
          <dl className="confirm-dialog-details">
            {details.map(([label, value]) => (
              <div
                className="confirm-dialog-row"
                key={label}
              >
                <dt>{label}</dt>

                <dd>{value}</dd>
              </div>
            ))}
          </dl>
        )}


        <div className="confirm-dialog-actions">

          <button
            className="confirm-dialog-cancel"
            type="button"
            disabled={busy}
            onClick={onCancel}
          >
            {cancelLabel}
          </button>

          <button
            className="confirm-dialog-confirm"
            type="button"
            disabled={busy}
            onClick={onConfirm}
          >
            {busy
              ? 'Submitting...'
              : confirmLabel}
          </button>

        </div>

      </div>

    </div>
  );
}


export default ConfirmDialog;
