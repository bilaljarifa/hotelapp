import { useEffect, useRef } from 'react'
import type { ReactNode } from 'react'

export default function DeskDialog({ titleId, onClose, children }: { titleId: string; onClose: () => void; children: ReactNode }) {
  const dialog = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const node = dialog.current
    node?.showModal()
    return () => node?.close()
  }, [])
  return <dialog ref={dialog} aria-labelledby={titleId} onCancel={onClose}>{children}</dialog>
}
