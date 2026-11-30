/**
 * Lightweight, always-needed public configuration.
 *
 * Split out of publicSeed.ts so production builds can drop the large demo
 * property/project/media arrays while still shipping CMS defaults and themes.
 */
import type { CMSConfig, ClientTheme } from '../types';

export const initialCMSConfig: CMSConfig = {
  agencyName: 'TaisarTownHub',
  tagline: 'Premier Real Estate Agency — Taiser Town, Scheme 45, Karachi',
  heroHeadline: 'Discover Premium Properties in. Taisar Town',
  heroSubtitle: 'Explore verified properties for sale in Taisar Town from trusted agencies and owners.',
  heroBackground: '/image.jpg',
  statsProjectsCount: '',
  statsPropertiesCount: '',
  statsSatisfiedClients: '',
  statsAcresPlanned: '',
  aboutTitle: 'Specialized Real Estate Experts in Taiser Town Scheme 45',
  aboutDescription: 'TaisarTownHub is an independent premier real estate brokerage and consultancy agency dedicated to connecting buyers, overseas investors, and developers with prime opportunities in Taiser Town (MDA Scheme 45), Karachi. With unmatched sector-by-sector knowledge and transparent documentation assistance, we guide you through safe, high-yielding property decisions.',
  aboutMission: 'To bring international-standard transparency, digital-first property discovery, and reliable verification to Karachi’s most promising developmental frontier.',
  aboutVision: 'To build a transparent real estate ecosystem for Taisar Town with secure property information and responsible agency connections.',
  officeAddress: 'Executive Tower 4B, Main Northern Bypass Road, Scheme 45 Entrance, Karachi, Sindh, Pakistan',
  contactPhone: '+92 321 8292831',
  contactWhatsApp: '+92 321 8292831',
  contactEmail: 'contact@taisartownhub.com',
  workingHours: 'Mon - Sat: 10:00 AM - 8:00 PM | Sun: Site Visits Only',
  googleMapEmbedUrl: 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d115712.57140134595!2d67.04239828230559!3d25.02987179040371!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3eb34676156e5229%3A0xe5a3637e7d6928aa!2sTaiser%20Town%2C%20Karachi%2C%20Sindh!5e0!3m2!1sen!2spk!4v1700000000000!5m2!1sen!2spk',
  facebookUrl: '',
  youtubeUrl: '',
  instagramUrl: '',
  seoTitle: 'TaisarTownHub | Taiser Town Properties for Sale',
  seoDescription: 'Browse agency-listed residential plots, homes and commercial properties for sale in Taisar Town Scheme 45, Karachi.',
  noticeBannerText: 'TaisarTownHub — Taiser Town Scheme 45 properties for sale.'
};

export const clientThemes: ClientTheme[] = [
  {
    id: 'taisartown-navy',
    name: 'TaisarTownHub (Classic Luxury)',
    agencyName: 'TaisarTownHub',
    tagline: 'Premier Real Estate Agency & Development Showcase',
    primaryColor: '#0B1220',
    primaryAccent: '#E7C878',
    headerBg: 'bg-[#0B1220]/90',
    heroBadge: 'Taisar Town Properties Only',
    description: 'Deep royal navy blue with warm champagne gold accents. Perfect for high-end luxury brokerages and institutional developers.'
  },
  {
    id: 'samnan-emerald',
    name: 'Al-Samnan Elite (Prestige Emerald)',
    agencyName: 'Al-Samnan Elite Estates',
    tagline: 'Gated Living & High-Return Commercial Hubs',
    primaryColor: '#064E3B',
    primaryAccent: '#D97706',
    headerBg: 'bg-[#064E3B]/90',
    heroBadge: 'Certified Housing Societies & Gated Enclaves',
    description: 'Rich emerald green with warm amber gold highlights. Inspires stability, lush parks, and long-term generational wealth.'
  },
  {
    id: 'karachi-obsidian',
    name: 'Karachi Modern Realty (Sleek Obsidian)',
    agencyName: 'Karachi Modern Realty',
    tagline: 'Next-Generation Real Estate Advisory & FinTech Portals',
    primaryColor: '#0F172A',
    primaryAccent: '#F59E0B',
    headerBg: 'bg-[#0F172A]/90',
    heroBadge: 'Data-Driven Land Valuations & Fast Verification',
    description: 'Clean architectural slate with energetic amber and high-contrast typography for forward-thinking tech-driven agencies.'
  }
];
