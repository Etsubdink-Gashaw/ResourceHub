import React, { useState } from "react";
import Navigate from "../component/Nav";
import { Link, useNavigate } from "react-router-dom";
import Footer from "../component/Footer";
import { apiClient } from "../api/client";

function Signup() {
  const [user, setUser] = useState("");
  const [email, setEmail] = useState("");
  const [pass1, setPass1] = useState("");
  const [pass2, setPass2] = useState("");
  const [error, setError] = useState("");
  const [msg, setMsg] = useState("");
  const [isLoading, setIsLoading] = useState(false);

  const navigate = useNavigate();

  const handleInput = (e, type) => {
    setError("");
    const val = e.target.value;
    switch (type) {
      case "user":
        setUser(val);
        break;
      case "email":
        setEmail(val);
        break;
      case "pass1":
        setPass1(val);
        break;
      case "pass2":
        setPass2(val);
        break;
      default:
        break;
    }
  };

  const validateFields = () => {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!user || !email || !pass1 || !pass2) {
      setError("All fields are required");
      return false;
    }
    if (user.length < 3) {
      setError("Username must be at least 3 characters");
      return false;
    }
    if (!emailRegex.test(email)) {
      setError("Invalid email format");
      return false;
    }
    if (pass1.length < 8) {
      setError("Password must be at least 8 characters");
      return false;
    }
    if (pass1 !== pass2) {
      setError("Passwords do not match");
      return false;
    }
    return true;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!validateFields()) return;

    setIsLoading(true);
    setError("");
    setMsg("");

    try {
      const data = await apiClient.post("signup.php", {
        user: user,
        email: email,
        password: pass1,
        confirm_password: pass2,
      });

      setMsg(data.result || "Signup successful!");
      setUser("");
      setEmail("");
      setPass1("");
      setPass2("");
      navigate("/login");
    } catch (err) {
      setError(err.message || "An error occurred. Please try again.");
      console.error("Signup error:", err);
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className="bg-cover bg-center h-screen text-white" style={{ backgroundImage: "url('/images/book.png')" }}>
      <Navigate />
      <div className="flex m-16 ml-28">
        <div className="flex justify-center item-center rounded shadow-4xl p-8 mt-10 bg-[rgb(35,40,32)]">
          <form onSubmit={handleSubmit}>
            <p className="mb-2 w-44">
              {error ? (
                <span className="text-red-500">{error}</span>
              ) : (
                <span className="text-green-400">{msg}</span>
              )}
            </p>

            <label>Username</label><br />
            <input
              type="text"
              value={user}
              onChange={(e) => handleInput(e, "user")}
              className="focus:outline-none rounded text-black indent-2"
            />
            <br />
            <label>Email</label><br />
            <input
              type="email"
              value={email}
              onChange={(e) => handleInput(e, "email")}
              className="focus:outline-none rounded text-black indent-2"
            />
            <br />
            <label>Password</label><br />
            <input
              type="password"
              value={pass1}
              onChange={(e) => handleInput(e, "pass1")}
              className="focus:outline-none rounded text-black indent-2"
            />
            <br />
            <label>Confirm Password</label><br />
            <input
              type="password"
              value={pass2}
              onChange={(e) => handleInput(e, "pass2")}
              className="focus:outline-none rounded text-black indent-2"
            />
            <br /><br />
            <button
              type="submit"
              className="h-8 w-full bg-green-500 rounded hover:bg-green-600 disabled:bg-gray-400"
              disabled={isLoading}
            >
              {isLoading ? "Processing..." : "Signup"}
            </button>
            <p className="mt-4 text-sm">Have an account
              <Link to="/login" className="text-blue-400"> login</Link>
            </p>
          </form>
        </div>
      </div>
      <Footer />
    </div>
  );
}

export default Signup;
