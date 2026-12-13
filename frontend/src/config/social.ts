/**
 * Tautan sosial resmi.
 *
 * TODO: isi dengan akun resmi Fuzta Pizza. Selama masih string kosong,
 * tombolnya tidak ditampilkan — supaya situs tidak menautkan ke akun
 * yang belum tentu ada.
 */
export interface SocialLinks {
  instagram: string
  whatsapp: string
}

export const socialLinks: SocialLinks = {
  instagram: '',
  whatsapp: '',
}

export const hasSocialLinks = (links: SocialLinks): boolean =>
  links.instagram.trim() !== '' || links.whatsapp.trim() !== ''
