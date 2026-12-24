import Home from "./pages/Home";
import Login from "./pages/Login";
import Signup from "./pages/Signup";
import About from "./pages/Aboutus";
import Courses from "./pages/Courses";
import Notifications from "./pages/Notifications";
import Submissions from "./pages/admin/Submissions";
import Reports from "./pages/admin/Reports";
import SubmitResource from "./pages/SubmitResource";
import { ThemeProvider } from "./component/ThemeContext";
import { AuthProvider } from "./auth/AuthContext";

import BooksThirdYear from "./component/Books/BooksThirdYear";
import BooksFourthYear from "./component/Books/BooksFourthYear";
import BooksSecondYear from "./component/Books/BooksSecondYear";
import BooksFifthYear from "./component/Books/BooksFifthYear";

import HandoutsSecondYear from "./component/Handouts/HandoutsSecondYear";
import HandoutsThirdYear from "./component/Handouts/HandoutsThirdYear";
import HandoutsFourthYear from "./component/Handouts/HandoutsFourthYear";
import HandoutsFifthYear from "./component/Handouts/HandoutsFifthYear";

import { BrowserRouter, Routes, Route } from "react-router-dom";

function App() {
  return (
    <ThemeProvider> {/* Wrap app in ThemeProvider */}
      <AuthProvider> {/* Provides the authenticated user and token */}
        <BrowserRouter>
          <div className="min-h-screen bg-white text-black dark:bg-gray-900 dark:text-white transition-colors duration-300">
            <Routes>
              <Route path="/" element={<Home />} />
              <Route path="/login" element={<Login />} />
              <Route path="/signup" element={<Signup />} />
              <Route path="/about" element={<About />} />
              <Route path="/courses" element={<Courses />} />

              {/* Authenticated user surface */}
              <Route path="/notifications" element={<Notifications />} />
              <Route path="/submit" element={<SubmitResource />} />

              {/* Admin surfaces; backend enforces permissions, pages show a
                  friendly message for wrong roles. */}
              <Route path="/admin/submissions" element={<Submissions />} />
              <Route path="/admin/reports" element={<Reports />} />

              <Route path="/BooksThirdYear" element={<BooksThirdYear />} />
              <Route path="/BooksFourthYear" element={<BooksFourthYear />} />
              <Route path="/BooksSecondYear" element={<BooksSecondYear />} />
              <Route path="/BooksFifthYear" element={<BooksFifthYear />} />

              <Route path="/HandoutsSecondYear" element={<HandoutsSecondYear />} />
              <Route path="/HandoutsThirdYear" element={<HandoutsThirdYear />} />
              <Route path="/HandoutsFourthYear" element={<HandoutsFourthYear />} />
              <Route path="/HandoutsFifthYear" element={<HandoutsFifthYear />} />
            </Routes>
          </div>
        </BrowserRouter>
      </AuthProvider>
    </ThemeProvider>
  );
}

export default App;
