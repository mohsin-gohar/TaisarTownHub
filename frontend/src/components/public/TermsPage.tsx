import React from 'react';

/** Public legal page. Kept dependency-free so agents and crawlers get plain,
 *  machine-readable text without waiting on backend data. */
export const TermsPage: React.FC = () => (
  <main className="min-h-[70vh] px-4 py-20 sm:px-6 lg:px-8">
    <div className="mx-auto max-w-3xl">
      <h1 className="font-serif-luxury text-3xl font-bold text-white sm:text-4xl">Terms of Service</h1>
      <p className="mt-3 text-sm text-slate-400">Last updated: 30 November 2026</p>

      <div className="mt-8 space-y-6 text-sm leading-7 text-slate-300">
        <section>
          <h2 className="text-lg font-semibold text-white">1. About the service</h2>
          <p>
            TaisarTownHub is an agency-first property marketplace for verified plots, homes and commercial
            properties in Taiser Town (MDA Scheme 45), Karachi. Listings and agency information are provided
            for general information and do not constitute legal or financial advice.
          </p>
        </section>
        <section>
          <h2 className="text-lg font-semibold text-white">2. Acceptable use</h2>
          <p>
            You agree to use this site lawfully, not to scrape private or back-office surfaces, and not to
            submit false inquiries or impersonate another person or agency.
          </p>
        </section>
        <section>
          <h2 className="text-lg font-semibold text-white">3. Listings and verification</h2>
          <p>
            We aim to show accurate, verified public listings, but buyers must independently confirm title,
            MDA documentation, possession and pricing before any transaction.
          </p>
        </section>
        <section>
          <h2 className="text-lg font-semibold text-white">4. Privacy and contact</h2>
          <p>
            Enquiries are used only to respond to your request. For questions, email{' '}
            <a className="text-[#E7C878] underline" href="mailto:contact@taisartownhub.com">
              contact@taisartownhub.com
            </a>{' '}
            or call{' '}
            <a className="text-[#E7C878] underline" href="tel:+923218292831">
              +92 321 8292831
            </a>
            .
          </p>
        </section>
      </div>
    </div>
  </main>
);
