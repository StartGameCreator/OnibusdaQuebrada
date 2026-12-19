import { createBrowserRouter } from 'react-router'
import { Layout } from '@/components/Layout'
import { CoursePage, CoursesPage, MyCoursesPage } from '@/pages/CoursesPage'
import { AboutPage, AuthCallbackPage, LoginPage, NotFound, PrivacyPage } from '@/pages/InfoPages'

export const router = createBrowserRouter([
  {
    path: '/',
    element: <Layout />,
    children: [
      { index: true, element: <CoursesPage /> },
      { path: 'curso/:slug', element: <CoursePage /> },
      { path: 'meus-cursos', element: <MyCoursesPage /> },
      { path: 'sobre', element: <AboutPage /> },
      { path: 'privacidade', element: <PrivacyPage /> },
      { path: 'entrar', element: <LoginPage /> },
      { path: 'auth/retorno', element: <AuthCallbackPage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])
